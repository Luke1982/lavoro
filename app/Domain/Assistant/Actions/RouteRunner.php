<?php

namespace App\Domain\Assistant\Actions;

use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Signals\ChangeSentence;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Activity;
use App\Models\ActivityChange;
use App\Models\User;
use App\Support\RolledBack;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Session\Session;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\BusFake;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Runs an action the way the person's own click would: a request to the route,
 * through the application's own middleware, form request, policy, controller
 * and signals, as the person who is talking to the assistant, inside the
 * request they are already in.
 *
 * Nothing about an action is decided here. Whether it may happen, what it
 * accepts and what follows from it are the route's business; this only sends
 * the request and reads the answer the screen would have read: a 422 with the
 * form's own Dutch messages, a 403, or what the route flashed (form errors, an
 * error, a warning, a success).
 *
 * rehearse() runs it rolled back (RolledBack), with mail, queued work and
 * outgoing HTTP held back, every disk replaced by one that only notes what
 * would be written (RehearsalDisk), and the session and cookies put back after,
 * and reports what the timeline would have recorded, what would have been sent
 * and stored, and whether mail goes out once it is saved for real. A rehearsal
 * of something that makes a record uses up a number, as any rolled-back insert
 * does; the next werkbon skips it. run() keeps whatever the route did, the
 * session included, as the click would have.
 */
final class RouteRunner
{
    /** What a route may flash, read as the screen would show it. */
    private const FLASHES = ['errors', 'error', 'warning', 'success', 'info'];

    /**
     * @param  array<string, int|string>  $parameters
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files  uploads, by the form's field name
     */
    public function run(Action $action, array $parameters, array $data, User $user, array $files = []): Outcome
    {
        return $this->send($action, $parameters, $data, $user, $files);
    }

    /**
     * @param  array<string, int|string>  $parameters
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files  uploads, by the form's field name
     */
    public function rehearse(Action $action, array $parameters, array $data, User $user, array $files = []): Outcome
    {
        [$outcome, $recorded, $effects, $contacted] = $this->heldBack(function (array $held) use ($action, $parameters, $data, $user, $files) {
            $since = (int) Activity::query()->max('id');
            $level = DB::connection()->transactionLevel();
            $outcome = $this->send($action, $parameters, $data, $user, $files);

            return [
                $outcome,
                $this->recorded($since, $user),
                [...$this->sent($held['disks']), ...$this->afterSaving($level)],
                Http::recorded()->isNotEmpty(),
            ];
        });

        return $outcome->with(array_values(array_unique([...$this->named($recorded), ...$effects])), $contacted);
    }

    /**
     * A page as the person's browser gets it when they click to it: a GET to
     * $path answered as Inertia's page (the component and its props), through
     * the same middleware, form request, policy and controller, so it holds
     * exactly what their screen would show. Run like a rehearsal: whatever the
     * page does on the way (marking something read, a call out) is not kept and
     * does not leave, which is why what it flashed is read here, before the
     * session is put back.
     *
     * @return array{0: Response, 1: array<string, mixed>} the response, and what the page flashed
     */
    public function open(string $path, User $user): array
    {
        return $this->heldBack(fn () => [$this->visit($path, $user), $this->flashed($this->session())]);
    }

    /**
     * Runs $work with a fresh copy of $user as the signed-in person, as the route
     * would have them: a form that asks Auth::user() rather than its request gets
     * the same answer, and whatever a route does to that person in memory (its
     * own name changed, its rights cached) stays with the copy.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function asThePerson(User $user, Closure $work): mixed
    {
        $guard = auth()->guard();
        $previous = $guard->hasUser() ? $guard->user() : null;
        $guard->setUser($user->fresh() ?? $user);

        try {
            return $work();
        } finally {
            $previous === null ? $guard->forgetUser() : $guard->setUser($previous);
        }
    }

    /**
     * @param  array<string, int|string>  $parameters
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files
     */
    private function send(Action $action, array $parameters, array $data, User $user, array $files): Outcome
    {
        $session = $this->session();
        $request = $this->requestFor($action, $parameters, $data, $files, $session);

        /** The request that goes is the action that was named, whatever was put in its parameters. */
        try {
            $matched = app('router')->getRoutes()->match($request)->getName();
        } catch (Throwable) {
            $matched = null;
        }

        if ($matched !== $action->name) {
            return Outcome::refused('Deze gegevens leiden naar een andere actie dan ' . $action->name . '.');
        }

        $response = $this->through($request, $user);

        return $this->outcomeOf($response, $this->flashed($session));
    }

    /**
     * The visit Inertia's own router makes when someone clicks to a page: the
     * same headers, so a controller that answers a JSON request differently
     * (expectsJson) answers this one as it answers the click.
     */
    private function visit(string $path, User $user): Response
    {
        $request = Request::create($path, 'GET', [], $this->sessionCookie($this->session()), [], [
            ...$this->serverOf(),
            'HTTP_ACCEPT' => 'text/html, application/xhtml+xml',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            'HTTP_X_INERTIA' => 'true',
        ]);
        $request->headers->set('X-Inertia-Version', (string) app(HandleInertiaRequests::class)->version($request));

        return $this->through($request, $user);
    }

    /** Sends $request through the application as $user, and puts back the request the person is in. */
    private function through(Request $request, User $user): Response
    {
        $outer = app('request');

        try {
            return $this->asThePerson($user, fn () => app(Kernel::class)->handle($request));
        } finally {
            app()->instance('request', $outer);
            Facade::clearResolvedInstance('request');
        }
    }

    /**
     * The person's own session, which the route reads its CSRF token from and
     * keeps what it flashes in. Started here when nothing did (a command), so
     * there is a token to send.
     */
    private function session(): Session
    {
        $session = app('session')->driver();

        if (!$session->isStarted()) {
            $session->start();
        }

        return $session;
    }

    /**
     * The request the screen would send: the route's own URL and method, the data
     * as a form posts it, answered as JSON so a refusal comes back as words and
     * not as a redirect, with the person's session and its CSRF token.
     *
     * @param  array<string, int|string>  $parameters
     * @param  array<string, mixed>  $data
     * @param  array<string, UploadedFile>  $files
     */
    private function requestFor(Action $action, array $parameters, array $data, array $files, Session $session): Request
    {
        return Request::create(route($action->name, $parameters, false), $action->method, $data, $this->sessionCookie($session), $files, [
            ...$this->serverOf(),
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            'HTTP_X_CSRF_TOKEN' => $session->token(),
        ]);
    }

    /**
     * Where the person's own request came from: the host the routes answer to and
     * the browser it came in by, nothing else of theirs.
     *
     * @return array<string, mixed>
     */
    private function serverOf(): array
    {
        $outer = app('request');

        return !$outer instanceof Request ? [] : array_intersect_key($outer->server->all(), array_flip([
            'HTTP_HOST', 'SERVER_NAME', 'SERVER_PORT', 'HTTPS', 'REMOTE_ADDR', 'HTTP_USER_AGENT', 'HTTP_REFERER',
        ]));
    }

    /**
     * The session cookie, and only that: the route finds its CSRF token in the
     * session, and nothing else of the browser's (a remembered login elsewhere)
     * has any business in it. Encrypted, as the browser sends it.
     *
     * @return array<string, string>
     */
    private function sessionCookie(Session $session): array
    {
        $name = (string) config('session.cookie');
        $encrypter = app('encrypter');

        return [$name => app(EncryptCookies::class)->isDisabled($name)
            ? $session->getId()
            : $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()) . $session->getId(), false)];
    }

    /**
     * What the route flashed, read right after it: the route's own session save
     * ages the flash, so its keys are then the ones under _flash.old.
     *
     * @return array<string, mixed>
     */
    private function flashed(Session $session): array
    {
        $keys = array_values(array_intersect((array) $session->get('_flash.old', []), self::FLASHES));

        return array_combine($keys, array_map(fn (string $key) => $session->get($key), $keys));
    }

    /** @param  array<string, mixed>  $flashed */
    private function outcomeOf(Response $response, array $flashed): Outcome
    {
        $status = $response->getStatusCode();
        $body = json_decode((string) $response->getContent(), true);
        $message = is_array($body) && is_string($body['message'] ?? null) ? $body['message'] : null;

        if ($status < 400) {
            $errors = ($flashed['errors'] ?? null) instanceof ViewErrorBag ? $flashed['errors']->getBag('default')->toArray() : [];
            $warning = $flashed['warning'] ?? $flashed['error'] ?? null;

            return match (true) {
                $errors !== [] => Outcome::refused('Zo kan het niet worden opgeslagen.', $errors),
                isset($flashed['error']) && !isset($flashed['success']) => Outcome::refused((string) $flashed['error']),
                default => Outcome::done(trim(($flashed['success'] ?? $flashed['info'] ?? $message ?? '') . (is_string($warning) ? ' Let op: ' . $warning : '')) ?: null),
            };
        }

        if ($status === 422) {
            return Outcome::refused($message ?? 'Zo kan het niet worden opgeslagen.', is_array($body['errors'] ?? null) ? $body['errors'] : []);
        }

        if ($status >= 500) {
            Log::error('Een actie via de assistent liep vast', ['status' => $status, 'body' => mb_substr((string) $response->getContent(), 0, 1000)]);
        }

        return Outcome::refused(match (true) {
            $status === 403 => 'Je hebt hier geen rechten voor.',
            $status === 404 => 'Dat record bestaat niet (meer).',
            $status === 429 => 'Even wachten: er is te vaak achter elkaar opgeslagen.',
            $status === 401, $status === 419 => 'Je sessie is verlopen; laad de pagina opnieuw.',
            default => $message ?? 'Er ging iets mis bij het uitvoeren.',
        });
    }

    /**
     * What the timeline recorded in the rehearsal, in its own words, as this
     * person may read it, with the record each entry is about. Read inside the
     * rolled-back transaction, whose snapshot holds nobody else's entries made
     * meanwhile.
     *
     * @return array<int, array{text: string, class: ?string, id: mixed}>
     */
    private function recorded(int $since, User $user): array
    {
        return Activity::query()
            ->visibleTo($user->fresh() ?? $user)
            ->where('id', '>', $since)
            ->orderBy('id')
            ->with('fieldChanges')
            ->get()
            ->map(fn (Activity $activity) => [
                'text' => trim((string) $activity->description) ?: ChangeSentence::of($activity->fieldChanges->map(fn (ActivityChange $change) => [
                    'label' => $change->label ?? $change->field,
                    'old_label' => $change->old_label ?? $change->old_value,
                    'new_label' => $change->new_label ?? $change->new_value,
                ])),
                'class' => is_string($activity->subject_type) && is_subclass_of($activity->subject_type, Model::class) ? $activity->subject_type : null,
                'id' => $activity->subject_id,
            ])
            ->filter(fn (array $entry) => $entry['text'] !== '')
            ->values()
            ->all();
    }

    /**
     * The entries as the button says them, each after the record it is about. A
     * record the rehearsal made is gone again once it is rolled back, and its
     * number with it: it is called new.
     *
     * @param  array<int, array{text: string, class: ?string, id: mixed}>  $recorded
     * @return array<int, string>
     */
    private function named(array $recorded): array
    {
        return array_map(function (array $entry) {
            if ($entry['class'] === null) {
                return $entry['text'];
            }

            $number = $entry['class']::query()->whereKey($entry['id'])->exists() ? ' #' . $entry['id'] : ' (nieuw)';

            return ucfirst(RecordKinds::noun($entry['class'])) . $number . ': ' . $entry['text'];
        }, $recorded);
    }

    /**
     * The mail that would have gone out, how much would have been queued, what
     * would have been stored or removed, and whether another service would have
     * been called, whose answer a rehearsal cannot know.
     *
     * @param  array<string, RehearsalDisk>  $disks
     * @return array<int, string>
     */
    private function sent(array $disks): array
    {
        $effects = [];

        foreach ([...Mail::sent(fn (Mailable $mail) => true)->all(), ...Mail::queued(fn (Mailable $mail) => true)->all()] as $mail) {
            $to = implode(', ', array_column($mail->to, 'address'));
            $subject = method_exists($mail, 'envelope') ? ($mail->envelope()->subject ?? null) : null;
            $effects[] = 'E-mail' . ($to === '' ? '' : ' aan ' . $to) . ($subject ? ': ' . $subject : '');
        }

        $jobs = array_sum(array_map('count', Queue::pushedJobs())) + $this->dispatched(Bus::getFacadeRoot());

        if ($jobs > 0) {
            $effects[] = $jobs === 1 ? 'Daarna volgt nog een taak' : 'Daarna volgen nog ' . $jobs . ' taken';
        }

        $written = array_sum(array_map(fn (RehearsalDisk $disk) => count($disk->written), $disks));
        $deleted = array_sum(array_map(fn (RehearsalDisk $disk) => count($disk->deleted), $disks));

        if ($written > 0) {
            $effects[] = $written === 1 ? 'Er wordt een bestand opgeslagen' : 'Er worden ' . $written . ' bestanden opgeslagen';
        }

        if ($deleted > 0) {
            $effects[] = $deleted === 1 ? 'Er wordt een bestand verwijderd' : 'Er worden ' . $deleted . ' bestanden verwijderd';
        }

        if (Http::recorded()->isNotEmpty()) {
            $effects[] = 'Er wordt contact gemaakt met een andere dienst; wat die terugzegt, kan vooraf niet getoond worden';
        }

        return $effects;
    }

    /** The jobs the fake took in: queued, run on the spot, after the response, and each batch as one. */
    private function dispatched(BusFake $bus): int
    {
        return (fn () => array_sum(array_map('count', [...$this->commands, ...$this->commandsSync, ...$this->commandsAfterResponse]))
            + count($this->batches))->call($bus);
    }

    /**
     * Whether the save sends e-mail once it is committed. Those steps wait for
     * the commit, so a rehearsal never reaches them, and running them here is no
     * option: one of their neighbours talks to Google directly, another deletes
     * files. The other steps that wait (the agenda, the bookkeeping link, tidying
     * up files) queue on every change and mostly find nothing to do, so naming
     * them would be noise; mail is what a person needs to know about.
     *
     * @return array<int, string>
     */
    private function afterSaving(int $level): array
    {
        $manager = app('db.transactions');

        foreach ([...$manager->getPendingTransactions(), ...$manager->getCommittedTransactions()] as $transaction) {
            foreach ($transaction->level < $level ? [] : $transaction->getCallbacks() as $callback) {
                $listener = (new \ReflectionFunction($callback))->getStaticVariables()['listener'] ?? null;

                if (is_object($listener) && preg_match('/Mail|Email/', $listener::class)) {
                    return ['Na het opslaan gaan de e-mails van dit scherm uit, als er een is ingesteld'];
                }
            }
        }

        return [];
    }

    /**
     * Runs $work rolled back, with everything that would leave or stay held back
     * (holdBackWhatLeaves), and puts it all back after, whatever happens.
     *
     * @template T
     *
     * @param  Closure(array<string, mixed>): T  $work  given what was held back
     * @return T
     */
    private function heldBack(Closure $work): mixed
    {
        $held = $this->holdBackWhatLeaves();

        try {
            return RolledBack::run(fn () => $work($held));
        } finally {
            $this->letGoAgain($held);
        }
    }

    /**
     * Everything a rehearsal must not let out or keep, set aside to be put back:
     * mail, queues, jobs and outgoing calls swapped for fakes, every local disk
     * for one that only notes, and the session and queued cookies as they were,
     * since the route writes both and a rollback takes neither back.
     *
     * @return array{mail: object, queue: object, bus: object, http: object, disks: array<string, RehearsalDisk>, real: array<string, FilesystemAdapter>, session: array<string, mixed>, cookies: array<int, string>}
     */
    private function holdBackWhatLeaves(): array
    {
        $held = [
            'mail' => Mail::getFacadeRoot(),
            'queue' => Queue::getFacadeRoot(),
            'bus' => Bus::getFacadeRoot(),
            'http' => Http::getFacadeRoot(),
            'disks' => [],
            'real' => [],
            'session' => $this->session()->all(),
            'cookies' => array_map(fn ($cookie) => $cookie->getName() . '|' . $cookie->getPath(), Cookie::getQueuedCookies()),
        ];

        try {
            Mail::fake();
            Queue::fake();
            Bus::fake();
            Http::swap(new HttpFactory(app('events')));
            Http::fake();

            foreach (config('filesystems.disks') as $name => $disk) {
                if (($disk['driver'] ?? null) === 'local' && ($real = Storage::disk($name)) instanceof FilesystemAdapter) {
                    $held['real'][$name] = $real;
                    $held['disks'][$name] = RehearsalDisk::over($real);
                    Storage::set($name, $held['disks'][$name]);
                }
            }
        } catch (Throwable $e) {
            $this->letGoAgain($held);

            throw $e;
        }

        return $held;
    }

    /** @param  array{mail: object, queue: object, bus: object, http: object, disks: array<string, RehearsalDisk>, real: array<string, FilesystemAdapter>, session: array<string, mixed>, cookies: array<int, string>}  $held */
    private function letGoAgain(array $held): void
    {
        Mail::swap($held['mail']);
        Queue::swap($held['queue']);
        Bus::swap($held['bus']);
        Http::swap($held['http']);

        foreach ($held['real'] as $name => $disk) {
            Storage::set($name, $disk);
        }

        $session = $this->session();
        $session->flush();
        $session->put($held['session']);

        foreach (Cookie::getQueuedCookies() as $cookie) {
            if (!in_array($cookie->getName() . '|' . $cookie->getPath(), $held['cookies'], true)) {
                Cookie::unqueue($cookie->getName(), $cookie->getPath());
            }
        }
    }
}

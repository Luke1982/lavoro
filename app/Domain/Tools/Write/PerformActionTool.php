<?php

namespace App\Domain\Tools\Write;

use App\Domain\Assistant\Actions\Action;
use App\Domain\Assistant\Actions\Outcome;
use App\Domain\Assistant\Actions\RouteRunner;
use App\Domain\Assistant\ConversationFiles;
use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Tools\ChecksBeforeConfirming;
use App\Domain\Tools\SealsWhatWasAgreed;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolExecutor;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Domain\Tools\Write\Concerns\ValidatesLikeTheForm;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Throwable;
use WeakMap;

/**
 * Anything a person can save on a screen, done for them by the route of that
 * screen: the same form, the same policy, the same controller, the same signals.
 *
 * What exists is read from the code (Action): every changing route of the app
 * with a form request. What it accepts is the form's rules, given to the model
 * once a try has shown the person may use that screen; whether they may is the
 * route's middleware and the form's authorize(). Before the button the action is
 * rehearsed and rolled back (RouteRunner::rehearse), so the button says what the
 * timeline would record and what would be sent, not what the model meant to do.
 * After the click it runs once, for real, as the person, recorded as done
 * through the assistant.
 *
 * The request that runs is the action that was named: its record numbers are
 * bound by the route's own binding, a field starting with an underscore (the
 * way a form turns a save into a delete) is refused, and so is anything a chat
 * cannot honestly give: a signature, somebody's consent, a password or a key.
 *
 * A change sends only what changes. A field the form requires and the model did
 * not give is filled with the record's own value, as the screen's form would
 * have sent it; any other field is left out, so the form leaves it alone.
 */
class PerformActionTool implements ChecksBeforeConfirming, SealsWhatWasAgreed, Tool
{
    use ValidatesLikeTheForm;

    /** Fields no chat can give: a signature, someone's own consent; and every secret (ToolExecutor::SECRETS). */
    private const NOT_FROM_A_CHAT = '/signature|signed_by|consent|terms_accepted|cooling_off/i';

    /** What a record number in a route may look like: no slash, no question mark, nothing that leaves the route. */
    private const PARAMETER = '/^[A-Za-z0-9_-]+$/';

    /** @var WeakMap<ToolCall, Outcome> Rehearsals by call: the check before the button, its preview and its seal share one. */
    private WeakMap $rehearsed;

    /** @var WeakMap<ToolCall, array<string, mixed>|string> The route's records by call, bound once. */
    private WeakMap $bindings;

    public function __construct(private readonly RouteRunner $runner)
    {
        $this->rehearsed = new WeakMap;
        $this->bindings = new WeakMap;
    }

    public static function name(): string
    {
        return 'perform_action';
    }

    public function description(): string
    {
        return 'Doet iets wat de gebruiker ook op een scherm kan opslaan, wijzigen, verwijderen of versturen, via precies '
            . 'die route en regels. Alleen als er geen eigen tool voor is. De acties staan onder "Acties" in wat het '
            . 'systeem bijhoudt. Zonder fields krijg je de velden en hun regels. Wordt eerst geprobeerd zonder op te '
            . 'slaan; de gebruiker ziet wat er verandert en bevestigt.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'description' => 'De naam van de actie, zoals serviceorders.update of remarks.store.',
                ],
                'parameters' => [
                    'type' => 'object',
                    'description' => 'De records in de route, met de naam tussen {}: {"serviceorder": 800}.',
                ],
                'fields' => [
                    'type' => 'object',
                    'description' => 'Alleen de velden die veranderen of nodig zijn, met hun veldnaam: {"service_order_stage_id": 5}.',
                ],
                'files' => [
                    'type' => 'object',
                    'description' => 'Bestand uit dit gesprek per bestandsveld: {"report": "verslag.txt"}.',
                ],
            ],
            'required' => ['action'],
            'additionalProperties' => false,
        ];
    }

    /**
     * The form's own authorize(), given the records the route binds, as the
     * person. An action or record that cannot be found passes, so the check
     * before confirming can say which exist; a check that broke has not said yes.
     */
    public function authorize(User $user, array $arguments): bool
    {
        $action = Action::named(is_string($arguments['action'] ?? null) ? $arguments['action'] : null);
        $bound = $action === null ? null : $this->bind($action, is_array($arguments['parameters'] ?? null) ? $arguments['parameters'] : []);

        if ($action === null || !is_array($bound)) {
            return true;
        }

        try {
            return $this->runner->asThePerson($user, fn () => $this->allowedAsTheFormWould($action->request, $user, $bound));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Een route kiezen en de velden uit de regels van het formulier halen, met de fouten als hulp. */
    public static function difficulty(): int
    {
        return 6;
    }

    public function requiresConfirmation(): bool
    {
        return true;
    }

    public static function availableTo(): array
    {
        return ToolProfile::all();
    }

    public function refusalBeforeConfirming(ToolCall $call): ?ToolResult
    {
        $action = Action::named($call->stringArgument('action'));

        if ($action === null) {
            $near = Action::near((string) $call->stringArgument('action'));

            return ToolResult::failed('Die actie bestaat niet.' . ($near === [] ? ' De acties staan onder "Acties".' : ' Wel: ' . implode(', ', $near) . '.'));
        }

        $bound = $this->bound($call, $action);

        if (is_string($bound)) {
            return ToolResult::failed($bound);
        }

        $forbidden = array_values(array_filter(
            array_map('strval', [...array_keys(Arr::dot($this->fields($call))), ...array_keys($this->files($call))]),
            fn (string $field) => collect(explode('.', $field))->contains(
                fn (string $part) => str_starts_with($part, '_') || preg_match(self::NOT_FROM_A_CHAT, $part) || preg_match(ToolExecutor::SECRETS, $part),
            ),
        ));

        if ($forbidden !== []) {
            return ToolResult::failed('Deze velden kun je niet via de chat geven: ' . implode(', ', $forbidden)
                . '. Een handtekening, een akkoord van iemand anders, een wachtwoord of een sleutel geeft de gebruiker zelf, op het scherm.');
        }

        if ($missing = $this->missingFile($call)) {
            return ToolResult::failed($missing);
        }

        $outcome = $this->rehearsal($call, $action, $bound);

        if ($outcome->confirmable()) {
            return null;
        }

        /** The form's fields only once the try reached the form: the person may use the screen, only not with this. */
        $reached_the_form = $outcome->errors !== [];

        return ToolResult::failedWith(
            array_filter(['actie' => $action->name, 'fout' => $outcome->complaint(), 'velden' => $reached_the_form ? $this->fieldsOf($action, $call->user, $bound) : null]),
            ($call->wasGiven('fields') || $call->wasGiven('files') ? 'Zo lukt het niet: ' : 'Geef in fields wat je wilt opslaan; ') . $outcome->complaint(),
        );
    }

    /**
     * What would happen, as the rehearsal found it: the timeline's own sentences,
     * what is sent, what follows, and the screen's own message. Where the
     * timeline records nothing, the fields that are sent, so the button never
     * hides what it saves.
     */
    public function previewOf(ToolCall $call): string
    {
        $action = Action::named($call->stringArgument('action'));
        $bound = $action === null ? null : $this->bound($call, $action);

        if ($action === null || !is_array($bound)) {
            return 'Deze actie kan niet worden uitgevoerd.';
        }

        $outcome = $this->rehearsal($call, $action, $bound);
        $own = $this->subjectPrefix($action, $bound);
        $lines = $outcome->effects !== [] ? $outcome->effects : $this->given($call);

        if ($outcome->done && $outcome->message !== null && !in_array($outcome->message, $lines, true)) {
            $lines[] = $outcome->message;
        }

        return $this->title($action, $bound) . "\n" . implode("\n", array_map(
            fn (string $line) => '• ' . ($own !== null && str_starts_with($line, $own) ? substr($line, strlen($own)) : $line),
            $lines ?: ['Er verandert niets dat op een tijdlijn komt.'],
        ));
    }

    /**
     * What was agreed to: this action on these records with these fields, the
     * records as they were then, and what the button said would follow. Changed
     * since, the click asks again rather than doing something the button did not
     * say to a record that is no longer the one on it.
     */
    public function sealOf(ToolCall $call): string
    {
        $action = Action::named($call->stringArgument('action'));
        $bound = $action === null ? [] : $this->bound($call, $action);
        $records = is_array($bound) ? array_filter($bound, fn ($value) => $value instanceof Model) : [];

        return json_encode([
            $call->stringArgument('action'),
            $this->parameters($call),
            $this->fields($call),
            array_map(fn (array $file) => md5_file($file['path']), $this->conversationFiles($call)),
            array_map(fn (Model $record) => $record->getAttribute($record->getUpdatedAtColumn() ?? 'updated_at'), $records),
            $action === null || !is_array($bound) ? [] : $this->rehearsal($call, $action, $bound)->effects,
        ]);
    }

    public function execute(ToolCall $call): ToolResult
    {
        $action = Action::named($call->stringArgument('action'));
        $bound = $action === null ? 'Die actie bestaat niet.' : $this->bound($call, $action);

        if ($action === null || is_string($bound)) {
            return ToolResult::failed(is_string($bound) ? $bound : 'Die actie bestaat niet.');
        }

        if ($missing = $this->missingFile($call)) {
            return ToolResult::failed($missing);
        }

        $outcome = $this->runner->run($action, $this->parameters($call), $this->dataFor($action, $call, $bound), $call->user, $this->uploads($call));

        if (!$outcome->done) {
            return ToolResult::failed('Het is niet gelukt: ' . $outcome->complaint());
        }

        $record = $this->subjectOf($action, $bound);
        $title = $this->title($action, $bound);
        $link = $record === null || $action->removes() || !$record::query()->whereKey($record->getKey())->exists()
            ? null
            : RecordKinds::page($record::class, (int) $record->getKey());

        return ToolResult::ok(array_filter(['gedaan' => $title, 'melding' => $outcome->message, 'link' => $link]), $title . ': gedaan.');
    }

    /** @param  array<string, mixed>  $bound */
    private function rehearsal(ToolCall $call, Action $action, array $bound): Outcome
    {
        return $this->rehearsed[$call] ??= $this->runner->rehearse(
            $action, $this->parameters($call), $this->dataFor($action, $call, $bound), $call->user, $this->uploads($call),
        );
    }

    /** @return array<string, mixed>|string */
    private function bound(ToolCall $call, Action $action): array|string
    {
        return $this->bindings[$call] ??= $this->bind($action, $this->parameters($call));
    }

    /**
     * The records the route binds, by its parameter names, bound by the router
     * itself as for the click (a record of another record's, a removed one the
     * route still opens, a choice from a fixed list); or what is wrong, in words.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>|string
     */
    private function bind(Action $action, array $given): array|string
    {
        $names = implode(', ', array_keys($action->parameters)) ?: 'geen';
        $unknown = array_diff(array_keys($given), array_keys($action->parameters));

        if ($unknown !== []) {
            return 'Deze actie kent geen parameter ' . implode(', ', $unknown) . '; wel: ' . $names . '.';
        }

        foreach ($action->parameters as $name => $class) {
            $value = $given[$name] ?? null;

            if (!is_scalar($value) || !preg_match(self::PARAMETER, (string) $value)) {
                return 'Geef in parameters ' . $name . ($class === null ? '' : ' (het nummer van de ' . RecordKinds::noun($class) . ')')
                    . '. Deze actie heeft: ' . $names . '.';
            }
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create(route($action->name, $given, false), $action->method));

            if ($route->getName() !== $action->name) {
                return 'Deze parameters leiden naar een andere actie.';
            }

            app('router')->substituteBindings($route);
            app('router')->substituteImplicitBindings($route);
        } catch (Throwable) {
            $subject = $action->subjectParameter();

            return $subject === null
                ? 'Een van de records in de route bestaat niet.'
                : ucfirst(RecordKinds::noun($action->parameters[$subject])) . ' #' . ($given[$subject] ?? '?') . ' bestaat niet.';
        }

        return $route->parameters();
    }

    /**
     * What the form receives: the fields the model gave, and for a change of a
     * record each field the form requires that the model left out, with the
     * record's own value, as the screen would have sent it.
     *
     * @param  array<string, mixed>  $bound
     * @return array<string, mixed>
     */
    private function dataFor(Action $action, ToolCall $call, array $bound): array
    {
        $data = $this->fields($call);
        $record = $this->subjectOf($action, $bound);

        if ($record === null || !$action->changesARecord()) {
            return $data;
        }

        foreach ($this->rulesOf($action, $call->user, $bound, $data) as $field => $rules) {
            $rules = $this->ruleList($rules);
            $needed = in_array('required', $rules, true) && !in_array('sometimes', $rules, true);

            if ($needed && !array_key_exists($field, $data) && !str_contains($field, '.')
                && !preg_match(self::NOT_FROM_A_CHAT, $field) && !preg_match(ToolExecutor::SECRETS, $field)
                && array_key_exists($field, $record->getAttributes())) {
                $value = $record->getAttribute($field);
                $data[$field] = $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $record->getRawOriginal($field) : $value);
            }
        }

        return $data;
    }

    /**
     * The form's fields for the model: each with its rules as the form writes
     * them, and what an application rule of its own was given (the kinds of
     * record a comment may hang off).
     *
     * @param  array<string, mixed>  $bound
     * @return array<string, string>
     */
    private function fieldsOf(Action $action, User $user, array $bound): array
    {
        return array_map(
            fn ($rules) => implode('|', array_map(fn ($rule) => $this->ruleText($rule), $this->ruleList($rules))),
            $this->rulesOf($action, $user, $bound, []),
        );
    }

    /**
     * @param  array<string, mixed>  $bound
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function rulesOf(Action $action, User $user, array $bound, array $data): array
    {
        try {
            $request = $this->formRequest($action->request, $data, $user, $bound);

            return (array) $this->runner->asThePerson(
                $user,
                fn () => (fn () => method_exists($this, 'rules') ? app()->call([$this, 'rules']) : [])->call($request),
            );
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return array<int, mixed> */
    private function ruleList(mixed $rules): array
    {
        return is_string($rules) ? explode('|', $rules) : (array) $rules;
    }

    private function ruleText(mixed $rule): string
    {
        return match (true) {
            is_string($rule) => $rule,
            $rule instanceof Enum => 'in:' . implode(',', array_map(
                fn ($case) => $case instanceof \BackedEnum ? $case->value : $case->name,
                (fn () => $this->type::cases())->call($rule),
            )),
            $rule instanceof \Stringable, is_object($rule) && method_exists($rule, '__toString') => (string) $rule,
            is_object($rule) && !$rule instanceof \Closure => $this->insideOf($rule),
            default => 'eigen controle',
        };
    }

    /** An application rule with what it was given, read from its properties. */
    private function insideOf(object $rule): string
    {
        $given = [];

        foreach ((new \ReflectionObject($rule))->getProperties() as $property) {
            $value = $property->getValue($rule);
            $values = is_array($value) ? array_filter($value, 'is_scalar') : (is_scalar($value) ? [$value] : []);

            if ($values !== []) {
                $given[] = $property->getName() . ': ' . implode(', ', array_slice($values, 0, 20));
            }
        }

        return class_basename($rule) . ($given === [] ? '' : ' (' . implode('; ', $given) . ')');
    }

    /**
     * "Werkbon #314 wijzigen", "Werkbon #314, taak #5 verwijderen", "Opmerking
     * aanmaken": every record the route names, so taking a machine off a werkbon
     * does not read as removing the machine.
     *
     * @param  array<string, mixed>  $bound
     */
    private function title(Action $action, array $bound): string
    {
        $records = array_map(
            fn (Model $record) => RecordKinds::noun($record::class) . ' #' . $record->getKey(),
            array_values(array_filter($bound, fn ($value) => $value instanceof Model)),
        );

        return ucfirst(trim(($records === [] ? $action->noun() : implode(', ', $records)) . ' ' . $action->verb()));
    }

    /**
     * The fields as they are sent, one per line, for a button whose rehearsal
     * left nothing on a timeline.
     *
     * @return array<int, string>
     */
    private function given(ToolCall $call): array
    {
        $lines = [];

        foreach (Arr::dot(ToolExecutor::withoutSecrets($this->fields($call))) as $field => $value) {
            $lines[] = $field . ': ' . Str::limit(match (true) {
                is_bool($value) => $value ? 'ja' : 'nee',
                $value === null, $value === '', $value === [] => '(leeg)',
                default => (string) $value,
            }, 80);
        }

        return $lines;
    }

    /**
     * How the timeline names the action's own record ("Werkbon #314: "), left off
     * its lines under a title that already says it.
     *
     * @param  array<string, mixed>  $bound
     */
    private function subjectPrefix(Action $action, array $bound): ?string
    {
        $record = $this->subjectOf($action, $bound);

        return $record === null ? null : ucfirst(RecordKinds::noun($record::class)) . ' #' . $record->getKey() . ': ';
    }

    /** @param  array<string, mixed>  $bound */
    private function subjectOf(Action $action, array $bound): ?Model
    {
        $subject = $action->subjectParameter();
        $record = $subject === null ? null : ($bound[$subject] ?? null);

        return $record instanceof Model ? $record : null;
    }

    /** @return array<string, mixed> */
    private function parameters(ToolCall $call): array
    {
        $parameters = $call->argument('parameters');

        return is_array($parameters) ? $parameters : [];
    }

    /** @return array<string, mixed> */
    private function fields(ToolCall $call): array
    {
        $fields = $call->argument('fields');

        return is_array($fields) ? $fields : [];
    }

    /** @return array<string, mixed> form field => the name of a file sent along in this conversation */
    private function files(ToolCall $call): array
    {
        $files = $call->argument('files');

        return is_array($files) ? $files : [];
    }

    /**
     * The files named in `files` that this conversation has, by form field.
     *
     * @return array<string, array{path: string, name: string}>
     */
    private function conversationFiles(ToolCall $call): array
    {
        $found = [];

        foreach ($this->files($call) as $field => $name) {
            $file = is_string($name) && filled($call->conversation) ? app(ConversationFiles::class)->named($call->conversation, $name) : null;

            if ($file !== null) {
                $found[(string) $field] = $file;
            }
        }

        return $found;
    }

    /** What to say when `files` names one this conversation does not have, and which it does. */
    private function missingFile(ToolCall $call): ?string
    {
        $missing = array_diff_key($this->files($call), $this->conversationFiles($call));

        if ($missing === []) {
            return null;
        }

        $sent = blank($call->conversation) ? [] : app(ConversationFiles::class)->names($call->conversation);

        return 'Het bestand voor ' . array_key_first($missing) . ' is niet in dit gesprek meegestuurd.'
            . ($sent === [] ? ' Vraag de gebruiker het bestand in de chat te zetten.' : ' Meegestuurd zijn: ' . implode(', ', $sent) . '.');
    }

    /**
     * Each file as the screen's file field sends it; a new one for every request.
     *
     * @return array<string, UploadedFile>
     */
    private function uploads(ToolCall $call): array
    {
        return array_map(
            fn (array $file) => new UploadedFile($file['path'], $file['name'], mime_content_type($file['path']) ?: null, null, true),
            $this->conversationFiles($call),
        );
    }
}

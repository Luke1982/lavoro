<?php

namespace App\Http\Controllers;

use App\Actions\Auth\CompleteLogin;
use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\UserSecondFactorChanged;
use App\Domain\TwoFactor\AuthenticatorApp;
use App\Domain\TwoFactor\EmailCode;
use App\Domain\TwoFactor\Passkeys;
use App\Domain\TwoFactor\PendingLogin;
use App\Domain\TwoFactor\TrustedDevices;
use App\Enums\TwoFactorMethod;
use App\Exceptions\Refusal;
use App\Http\Requests\TwoFactorChooseRequest;
use App\Http\Requests\TwoFactorCodeRequest;
use App\Http\Requests\TwoFactorPasskeyRequest;
use App\Http\Requests\TwoFactorPendingRequest;
use App\Listeners\Auth\RecordAuthFailure;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/**
 * The second step of logging in, between the password and the app.
 *
 * An administrator gives each person one or more methods. With more than one
 * the person first picks which to use this time ("choose"), and can go back to
 * that list from every screen. The screen for the method follows from what is
 * linked already:
 *
 *  - email: a code by mail.
 *  - authenticator / passkey, linked: the code from the app, or the
 *    fingerprint.
 *  - authenticator / passkey, not linked yet: first a code by mail, then the
 *    link is made. Otherwise whoever knows the password could link their own
 *    phone to someone else's account.
 *
 * Five wrong answers end the attempt: the password has to be given again.
 */
class TwoFactorController extends Controller
{
    private const MAX_FAILURES = 5;

    public function __construct(
        private EmailCode $email_code,
        private AuthenticatorApp $authenticator,
        private Passkeys $passkeys,
        private TrustedDevices $devices,
        private CompleteLogin $complete_login,
        private RecordAuthFailure $failures,
    ) {}

    public function show(TwoFactorPendingRequest $request): Response
    {
        $user = $request->loggingIn();
        $pending = $request->pending();
        $stage = $this->stage($user, $pending);
        $method = $this->chosen($user, $pending);

        return inertia('Auth/TwoFactorPage', [
            'stage' => $stage,
            'method' => $method?->value,
            'email' => $this->maskedEmail($user->email),
            'trustDays' => TrustedDevices::DAYS,
            'firstTime' => $method !== null && !$user->hasLinked($method),
            'options' => $this->options($user),
            ...match ($stage) {
                'email' => $this->mailCode($pending, $user),
                'authenticator_setup' => $this->authenticatorToLink($pending, $user),
                'passkey_setup' => $this->passkeyOptions($pending, $this->passkeys->creationOptions($user, $request)),
                'passkey' => $this->passkeyOptions($pending, $this->passkeys->requestOptions($user, $request)),
                default => [],
            },
        ]);
    }

    public function verify(TwoFactorCodeRequest $request): RedirectResponse
    {
        $user = $request->loggingIn();
        $pending = $request->pending();
        $code = $request->validated('code');

        return match ($this->stage($user, $pending)) {
            'email' => $this->verifyEmailCode($request, $user, $code),
            'authenticator_setup' => $this->linkAuthenticator($request, $user, $code),
            'authenticator' => $this->verifyAuthenticator($request, $user, $code),
            default => redirect()->route('two-factor.show'),
        };
    }

    public function passkey(TwoFactorPasskeyRequest $request): RedirectResponse
    {
        $user = $request->loggingIn();
        $pending = $request->pending();
        $stage = $this->stage($user, $pending);
        $options = $pending->pull('passkey_options');
        $credential = $request->validated('credential');

        if (!$options || !in_array($stage, ['passkey', 'passkey_setup'], true)) {
            return redirect()->route('two-factor.show');
        }

        if ($stage === 'passkey_setup') {
            $passkey = $this->passkeys->register($user, $options, $credential, $request);

            return $this->finish($request, $user, new UserSecondFactorChanged(
                $user,
                UserSecondFactorChanged::PASSKEY_ADDED,
                $passkey->name,
            ));
        }

        if (!$this->passkeys->verify($user, $options, $credential, $request)) {
            $this->refuse($request, $user, 'credential', 'Deze passkey werd niet herkend. Probeer het opnieuw.');
        }

        return $this->finish($request, $user);
    }

    /** Only where a mailed code is asked for; anywhere else it would be a mail nobody can use. */
    public function resend(TwoFactorPendingRequest $request): RedirectResponse
    {
        $user = $request->loggingIn();
        $pending = $request->pending();

        if ($this->stage($user, $pending) !== 'email') {
            return redirect()->route('two-factor.show');
        }

        $this->email_code->send($pending, $user);

        return redirect()->route('two-factor.show')->with('success', 'Er is een nieuwe code verstuurd.');
    }

    /** Picks one of several methods for this login, or goes back to the list with none. */
    public function choose(TwoFactorChooseRequest $request): RedirectResponse
    {
        $pending = $request->pending();
        $pending->put('method', $request->validated('method'));
        $pending->pull('passkey_options');

        return redirect()->route('two-factor.show');
    }

    private function stage(User $user, PendingLogin $pending): string
    {
        $method = $this->chosen($user, $pending);

        return match (true) {
            $method === null => 'choose',
            !$method->needsEnrolment() => 'email',
            !$user->hasLinked($method) => $pending->get('email_verified') ? $method->value . '_setup' : 'email',
            default => $method->value,
        };
    }

    /**
     * The method this login uses: the only one there is, or the one picked
     * from several. A login already under way when the second step was
     * switched off finishes with a code.
     */
    private function chosen(User $user, PendingLogin $pending): ?TwoFactorMethod
    {
        $methods = $user->twoFactorMethods();

        if ($methods->count() <= 1) {
            return $methods->first() ?? TwoFactorMethod::email;
        }

        return $methods->first(fn (TwoFactorMethod $method) => $method->value === $pending->get('method'));
    }

    /** What the person may pick from; only offered when there is more than one. */
    private function options(User $user): array
    {
        $methods = $user->twoFactorMethods();

        return $methods->count() < 2 ? [] : $methods->map(fn (TwoFactorMethod $method) => [
            'id' => $method->value,
            'name' => $method->label(),
            'linked' => $user->hasLinked($method),
        ])->all();
    }

    /**
     * Sends a code unless one that still works is out, so a reload does not
     * flood the inbox. Mail that cannot go out is said on the screen, not
     * swallowed: otherwise the person waits for nothing.
     */
    private function mailCode(PendingLogin $pending, User $user): array
    {
        if ($this->email_code->waiting($pending)) {
            return [];
        }

        try {
            $this->email_code->send($pending, $user);
        } catch (Refusal $refusal) {
            return ['mailError' => $refusal->getMessage()];
        }

        return [];
    }

    /** The secret waits in the pending login until a code from the app proves it was scanned. */
    private function authenticatorToLink(PendingLogin $pending, User $user): array
    {
        $secret = $pending->get('authenticator_secret') ?? $this->authenticator->newSecret();
        $pending->put('authenticator_secret', $secret);

        return [
            'qrCode' => $this->authenticator->qrCode($user, $secret),
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ];
    }

    /** What the device is asked; the answer is checked against exactly this, once. */
    private function passkeyOptions(PendingLogin $pending, string $options): array
    {
        $pending->put('passkey_options', $options);

        return ['passkeyOptions' => $options];
    }

    private function verifyEmailCode(TwoFactorPendingRequest $request, User $user, string $code): RedirectResponse
    {
        if (!$this->email_code->verify($request->pending(), $code)) {
            $this->refuse($request, $user, 'code', 'Deze code klopt niet of is verlopen.');
        }

        if (!$user->hasLinked($this->chosen($user, $request->pending()))) {
            $request->pending()->put('email_verified', true);

            return redirect()->route('two-factor.show');
        }

        return $this->finish($request, $user);
    }

    private function linkAuthenticator(TwoFactorPendingRequest $request, User $user, string $code): RedirectResponse
    {
        $secret = $request->pending()->get('authenticator_secret');
        $step = $secret ? $this->authenticator->verify($secret, $code, null) : null;

        if ($step === null) {
            $this->refuse($request, $user, 'code', 'Deze code klopt niet. Kijk of de tijd op je telefoon goed staat.');
        }

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        return $this->finish(
            $request,
            $user,
            new UserSecondFactorChanged($user, UserSecondFactorChanged::AUTHENTICATOR_LINKED),
        );
    }

    private function verifyAuthenticator(TwoFactorPendingRequest $request, User $user, string $code): RedirectResponse
    {
        $step = $this->authenticator->verify($user->two_factor_secret, $code, $user->two_factor_last_step);

        if ($step === null) {
            $this->refuse($request, $user, 'code', 'Deze code klopt niet of is al gebruikt. Wacht op de volgende.');
        }

        $user->forceFill(['two_factor_last_step' => $step])->save();

        return $this->finish($request, $user);
    }

    private function finish(
        TwoFactorPendingRequest $request,
        User $user,
        ?UserSecondFactorChanged $signal = null,
    ): RedirectResponse {
        $device = $request->boolean('trust') ? $this->devices->trust($user, $request) : null;

        $response = ($this->complete_login)($request, $user, tenancy()->tenant, $device);

        if ($signal) {
            Signals::dispatch($signal);
        }

        return $response;
    }

    /**
     * A wrong answer goes in the same log as a wrong password, so fail2ban
     * counts it too. The fifth ends the attempt.
     */
    private function refuse(TwoFactorPendingRequest $request, User $user, string $field, string $message): never
    {
        $this->failures->secondStepFailed($request, $user->email);

        $pending = $request->pending();
        $failures = $pending->get('failures', 0) + 1;

        if ($failures >= self::MAX_FAILURES) {
            $pending->forget();

            throw ValidationException::withMessages(['email' => 'Te vaak een verkeerde code. Log opnieuw in.'])
                ->redirectTo(route('login'));
        }

        $pending->put('failures', $failures);

        throw ValidationException::withMessages([$field => $message]);
    }

    private function maskedEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2) . str_repeat('•', max(1, mb_strlen($name) - 2)) . '@' . $domain;
    }
}

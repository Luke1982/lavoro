<?php

namespace App\Domain\TwoFactor;

use App\Exceptions\Refusal;
use App\Mail\TwoFactorCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Six digits by e-mail, valid for ten minutes. Wrong guesses are counted by
 * the pending login, not per code, so asking for new codes does not buy new
 * tries.
 *
 * Only a hash is kept, in the pending login, and only once the mail has gone:
 * a code that never arrived is no reason to wait for the next one.
 */
final class EmailCode
{
    public const VALID_MINUTES = 10;

    private const RESEND_AFTER_SECONDS = 30;

    /** Whether a code that still works is out, so the screen does not send another on every reload. */
    public function waiting(PendingLogin $pending): bool
    {
        return $pending->get('email_code.expires_at', 0) > time();
    }

    public function send(PendingLogin $pending, User $user): void
    {
        if (time() - $pending->get('email_code.sent_at', 0) < self::RESEND_AFTER_SECONDS) {
            throw new Refusal('Er is net een code verstuurd. Wacht een halve minuut voor je een nieuwe vraagt.');
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        try {
            Mail::mailer('landlord')->to($user->email)->send(new TwoFactorCodeMail($code, $user->name));
        } catch (Throwable $e) {
            Log::error('The login code could not be mailed', ['user' => $user->id, 'error' => $e->getMessage()]);

            throw new Refusal('De e-mail met de code kon niet worden verstuurd. '
                . 'Probeer het zo opnieuw of neem contact op met je beheerder.');
        }

        $pending->put('email_code', [
            'hash' => Hash::make($code),
            'expires_at' => time() + self::VALID_MINUTES * 60,
            'sent_at' => time(),
        ]);
    }

    public function verify(PendingLogin $pending, string $given): bool
    {
        $right = $this->waiting($pending)
            && Hash::check(preg_replace('/\D/', '', $given), $pending->get('email_code.hash'));

        if ($right) {
            $pending->pull('email_code');
        }

        return $right;
    }
}

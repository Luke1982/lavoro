<?php

namespace App\Mail;

use App\Domain\TwoFactor\EmailCode;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;

/**
 * The code for the second step of logging in. Sent right away, not queued:
 * the person is waiting at the screen for it.
 *
 * It leaves through our own mailer, not the customer's: a customer whose mail
 * server is broken or not set up would otherwise lock everyone out. For the
 * same reason it wears Lavoro's design, not the customer's letterhead.
 */
class TwoFactorCodeMail extends Mailable
{
    use Queueable;

    public function __construct(public string $code, public string $name) {}

    public function build(): self
    {
        return $this->subject('Je inlogcode voor Lavoro: ' . $this->code)
            ->view('emails.two_factor_code')
            ->text('emails.two_factor_code_text')
            ->with(['minutes' => EmailCode::VALID_MINUTES]);
    }
}

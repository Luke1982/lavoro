<?php

namespace App\Http\Requests;

use App\Domain\TwoFactor\PendingLogin;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Only whoever just gave the right password may take the second step. Nobody
 * is logged in yet, so there is no policy to ask: the pending login in the
 * session is the permission.
 */
class TwoFactorPendingRequest extends FormRequest
{
    private ?User $logging_in = null;

    public function authorize(): bool
    {
        return $this->pending()->active();
    }

    public function rules(): array
    {
        return [];
    }

    public function pending(): PendingLogin
    {
        return PendingLogin::of($this->session());
    }

    /** Opens the customer's database and returns who is logging in; someone removed meanwhile starts over. */
    public function loggingIn(): User
    {
        return $this->logging_in ??= $this->pending()->enter() ?? $this->failedAuthorization();
    }

    /** No pending login means it expired; back to the password, not a 403. */
    protected function failedAuthorization(): never
    {
        $this->pending()->forget();

        throw new HttpResponseException(
            redirect()->route('login')->withErrors(['email' => 'Het inloggen duurde te lang. Log opnieuw in.'])
        );
    }
}

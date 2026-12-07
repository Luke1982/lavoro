<?php

namespace App\Http\Controllers;

use App\Actions\Auth\CompleteLogin;
use App\Domain\TwoFactor\Passkeys;
use App\Domain\TwoFactor\TrustedDevices;
use App\Http\Requests\PasskeyLoginRequest;
use App\Listeners\Auth\RecordAuthFailure;
use App\Models\Central\PasskeyTenantLookup;
use App\Models\Passkey;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Logging in with a passkey alone, from the login screen: no address, no
 * password. A passkey already is two steps in one -- the device that holds it
 * and the fingerprint, face or PIN that unlocks it -- so it needs nothing else.
 *
 * Nobody has said who they are, so the device is asked for any passkey it holds
 * for this site. Its id finds the customer in the central list; the customer's
 * own database then decides, by the signature, whether it is any good.
 */
class PasskeyLoginController extends Controller
{
    private const SESSION_KEY = 'passkey_login';

    public function __construct(private Passkeys $passkeys) {}

    /** What the device is asked; the answer is checked against exactly this, once. */
    public function options(Request $request): Response
    {
        $options = $this->passkeys->requestOptions(null, $request);
        $request->session()->put(self::SESSION_KEY, $options);

        return response($options, 200, ['Content-Type' => 'application/json']);
    }

    public function store(
        PasskeyLoginRequest $request,
        TrustedDevices $devices,
        CompleteLogin $complete_login,
        RecordAuthFailure $failures,
    ): RedirectResponse {
        $options = $request->session()->pull(self::SESSION_KEY);
        $credential = $request->validated('credential');
        $credential_id = $options ? $this->passkeys->credentialId($credential) : null;
        $user = $credential_id ? $this->owner($credential_id) : null;

        if ($user && $this->passkeys->verify($user, $options, $credential, $request)) {
            $device = $devices->recognise($user, $request) ?? $devices->trust($user, $request);

            return $complete_login($request, $user, tenancy()->tenant, $device);
        }

        tenancy()->end();
        $failures->wrongProof($request, $user?->email);

        throw ValidationException::withMessages([
            'email' => 'Deze passkey werd niet herkend. Log in met je e-mailadres en wachtwoord.',
        ]);
    }

    /** Opens the database of the customer the passkey is listed under, and returns whose it is there. */
    private function owner(string $credential_id): ?User
    {
        $tenant_id = PasskeyTenantLookup::on('central')->find($credential_id)?->tenant_id;
        $tenant = $tenant_id ? Tenant::on('central')->find($tenant_id) : null;

        if (!$tenant) {
            return null;
        }

        tenancy()->initialize($tenant);

        return Passkey::where('credential_id', $credential_id)->first()?->user;
    }
}

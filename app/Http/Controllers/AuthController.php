<?php

namespace App\Http\Controllers;

use App\Actions\Auth\CompleteLogin;
use App\Domain\TwoFactor\PendingLogin;
use App\Domain\TwoFactor\TrustedDevices;
use App\Http\Requests\StoreUpdateAuthRequest;
use App\Models\Central\UserTenantLookup;
use App\Models\Tenant;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function create()
    {
        return inertia('Auth/LoginPage');
    }

    public function store(StoreUpdateAuthRequest $request, TrustedDevices $devices, CompleteLogin $complete_login)
    {
        $lookup = UserTenantLookup::on('central')->where('email', $request->email)->first();

        $tenant = $lookup ? Tenant::on('central')->find($lookup->tenant_id) : null;

        if (!$tenant) {
            throw ValidationException::withMessages(['email' => 'Kon niet inloggen']);
        }

        tenancy()->initialize($tenant);

        $guard = Auth::guard();
        $credentials = $request->only('email', 'password');

        /**
         * Checked without logging in: that waits for the second step. The
         * Failed event is what attempt() would have fired, and what writes the
         * refusal to the log fail2ban reads.
         */
        if (!$guard->validate($credentials)) {
            event(new Failed('web', $guard->getLastAttempted(), $credentials));
            tenancy()->end();

            throw ValidationException::withMessages(['email' => 'Kon niet inloggen']);
        }

        $user = $guard->getLastAttempted();
        $device = $devices->recognise($user, $request);

        /**
         * Someone without a second step stays logged in the way a trusted
         * device does: thirty days, listed on their profile.
         */
        if (!$device && $user->twoFactorMethods()->isEmpty()) {
            $device = $devices->trust($user, $request);
        }

        /**
         * A developer's own machine skips the second step, unless asked not
         * to. The doctor refuses APP_ENV=local under a real host name.
         */
        if ($device || (app()->isLocal() && !config('auth.second_step_locally'))) {
            return $complete_login($request, $user, $tenant, $device);
        }

        $request->session()->regenerate();
        PendingLogin::of($request->session())->begin($user, $tenant);

        return redirect()->route('two-factor.show');
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        cookie()->queue(cookie()->forget('tenant_id'));

        return redirect()->route('login');
    }
}

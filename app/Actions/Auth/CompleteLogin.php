<?php

namespace App\Actions\Auth;

use App\Domain\TwoFactor\PendingLogin;
use App\Models\Tenant;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The moment someone is logged in: after the second step, or straight after
 * the password on a device that is still trusted. The only place that logs a
 * person in; a new way in goes through here, after the second step.
 *
 * Staying logged in follows the trusted device, and ends when it does. Without
 * one the login lasts as long as the session, so an unticked "remember this
 * device" really forgets it; a remember-me cookie of its own would keep the
 * device logged in for years without the second step.
 *
 * From here the session carries the customer, and the tenant middleware takes
 * over.
 */
final class CompleteLogin
{
    public function __invoke(Request $request, User $user, Tenant $tenant, ?TrustedDevice $device): RedirectResponse
    {
        PendingLogin::of($request->session())->forget();

        $guard = Auth::guard();

        if ($device && $guard instanceof SessionGuard) {
            $guard->setRememberDuration(max(1, (int) now()->diffInMinutes($device->expires_at)));
        }

        $guard->login($user, $device !== null);

        $request->session()->put('tenant_id', $tenant->id);
        cookie()->queue(cookie()->forever('tenant_id', $tenant->id));
        $request->session()->regenerate();

        return redirect()->intended();
    }
}

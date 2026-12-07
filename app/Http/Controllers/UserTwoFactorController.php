<?php

namespace App\Http\Controllers;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\UserSecondFactorChanged;
use App\Domain\TwoFactor\TrustedDevices;
use App\Enums\TwoFactorMethod;
use App\Http\Requests\UserTwoFactorManageRequest;
use App\Http\Requests\UserTwoFactorUpdateRequest;
use App\Models\Passkey;
use App\Models\TrustedDevice;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The second step of logging in, on someone's profile: which methods they
 * have, and what is linked for them.
 *
 * Taking a method away throws away what belonged to it. Giving it back later
 * means linking it again, so an authenticator secret that once leaked does not
 * quietly start working again. Any change forgets the trusted devices too: the
 * new set applies from the very next login, everywhere.
 */
class UserTwoFactorController extends Controller
{
    public function __construct(private TrustedDevices $devices) {}

    public function update(UserTwoFactorUpdateRequest $request, User $user): RedirectResponse
    {
        $methods = TwoFactorMethod::set($request->validated('methods'));
        $before = $user->twoFactorMethods();

        if ($methods->map->value->all() === $before->map->value->all()) {
            return back();
        }

        DB::transaction(function () use ($user, $methods, $before) {
            $this->unlink($user, $before->reject(fn (TwoFactorMethod $method) => $methods->contains($method)));
            $user->forceFill(['two_factor_methods' => $methods])->save();
        });

        return back()->with('success', $methods->isEmpty()
            ? $user->name . ' logt voortaan in met alleen het wachtwoord.'
            : 'Bijgewerkt; dit geldt vanaf de volgende keer inloggen.');
    }

    /** For a lost or new phone: the link is made again at the next login, after a code by mail. */
    public function reset(UserTwoFactorManageRequest $request, User $user): RedirectResponse
    {
        $this->change($user, UserSecondFactorChanged::LINK_RESET, null, function () use ($user) {
            $this->unlink($user, collect(TwoFactorMethod::cases()));
            $user->save();
        });

        return back()->with('success', 'De koppeling is gewist en wordt bij de volgende keer inloggen opnieuw gemaakt.');
    }

    public function destroyPasskey(UserTwoFactorManageRequest $request, User $user, Passkey $passkey): RedirectResponse
    {
        $this->change($user, UserSecondFactorChanged::PASSKEY_REMOVED, $passkey->name, fn () => $passkey->delete());

        return back()->with('success', 'Passkey verwijderd.');
    }

    public function forgetDevices(UserTwoFactorManageRequest $request, User $user): RedirectResponse
    {
        $this->change(
            $user,
            UserSecondFactorChanged::DEVICES_FORGOTTEN,
            null,
            fn () => $this->devices->forgetAll($user),
        );

        return back()->with('success', 'Elk apparaat vraagt weer om de tweede stap.');
    }

    public function destroyDevice(UserTwoFactorManageRequest $request, User $user, TrustedDevice $trusted_device): RedirectResponse
    {
        $this->change(
            $user,
            UserSecondFactorChanged::DEVICE_FORGOTTEN,
            $trusted_device->name,
            fn () => $trusted_device->delete(),
        );

        return back()->with('success', 'Dit apparaat vraagt weer om de tweede stap.');
    }

    private function change(User $user, string $what, ?string $name, Closure $work): void
    {
        DB::transaction(function () use ($user, $what, $name, $work) {
            $work();
            Signals::dispatch(new UserSecondFactorChanged($user, $what, $name));
        });
    }

    /**
     * Throws away what was linked for these methods, and every device that
     * could skip the second step.
     *
     * @param  Collection<int, TwoFactorMethod>  $methods
     */
    private function unlink(User $user, Collection $methods): void
    {
        if ($methods->contains(TwoFactorMethod::authenticator)) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ]);
        }

        if ($methods->contains(TwoFactorMethod::passkey)) {
            $user->passkeys->each->delete();
        }

        $this->devices->forgetAll($user);
    }
}

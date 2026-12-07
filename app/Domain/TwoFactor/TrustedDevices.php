<?php

namespace App\Domain\TwoFactor;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A device that did the second step may skip it for thirty days, counted from
 * that moment and not extended by use: once a month the second step comes
 * back.
 *
 * The cookie holds random tokens and the database their hashes, one row per
 * person per device. A shared tablet keeps one token for everyone who logs in
 * on it, up to a handful, so one colleague logging in does not undo the
 * other's. A token only counts for the person it was made for, and only in the
 * customer's database it was stored in.
 *
 * A password change forgets every device of that person, and so do they
 * themselves or an administrator from the profile.
 */
final class TrustedDevices
{
    public const COOKIE = 'trusted_devices';

    public const DAYS = 30;

    private const TOKENS_PER_DEVICE = 5;

    /** The trusted device this request comes from, or null when it has to take the second step. */
    public function recognise(User $user, Request $request): ?TrustedDevice
    {
        $hashes = array_map(fn (string $token) => hash('sha256', $token), $this->tokens($request));

        $device = $hashes === [] ? null : $user->trustedDevices()->valid()->whereIn('token_hash', $hashes)->first();

        $device?->forceFill(['last_used_at' => now()])->save();

        return $device;
    }

    public function trust(User $user, Request $request): TrustedDevice
    {
        $user->trustedDevices()->where('expires_at', '<=', now())->get()->each->delete();

        $token = Str::random(64);

        $device = $user->trustedDevices()->create([
            'token_hash' => hash('sha256', $token),
            'name' => DeviceName::of((string) $request->userAgent()),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        $tokens = array_slice([$token, ...$this->tokens($request)], 0, self::TOKENS_PER_DEVICE);

        cookie()->queue(cookie(self::COOKIE, json_encode($tokens), self::DAYS * 24 * 60));

        return $device;
    }

    /**
     * Also voids the person's remember-me cookies: they last exactly as long
     * as the trust did, so a forgotten device would otherwise stay logged in
     * until its thirty days were up.
     */
    public function forgetAll(User $user): int
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        return $user->trustedDevices()->delete();
    }

    /** @return array<int, string> */
    private function tokens(Request $request): array
    {
        $tokens = json_decode((string) $request->cookie(self::COOKIE), true);

        return is_array($tokens) ? array_values(array_filter($tokens, 'is_string')) : [];
    }
}

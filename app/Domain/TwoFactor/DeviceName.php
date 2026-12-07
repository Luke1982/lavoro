<?php

namespace App\Domain\TwoFactor;

/**
 * What the profile calls a device -- the browser and the system it runs on, or
 * the app -- so a person recognises their own phone in the list of passkeys
 * and remembered devices.
 */
final class DeviceName
{
    public static function of(string $user_agent): string
    {
        if (str_contains($user_agent, 'Android') && str_contains($user_agent, '; wv)')) {
            return 'Lavoro-app op Android';
        }

        $browser = match (true) {
            str_contains($user_agent, 'Edg/') => 'Edge',
            str_contains($user_agent, 'Firefox/') => 'Firefox',
            str_contains($user_agent, 'Chrome/') => 'Chrome',
            str_contains($user_agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $system = match (true) {
            str_contains($user_agent, 'Android') => 'Android',
            (bool) preg_match('/iPhone|iPad/', $user_agent) => 'iPhone of iPad',
            str_contains($user_agent, 'Windows') => 'Windows',
            str_contains($user_agent, 'Mac OS') => 'Mac',
            str_contains($user_agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? $browser . ' op ' . $system : $browser;
    }
}

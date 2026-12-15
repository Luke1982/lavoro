<?php

namespace App\Domain\Vehicles;

/**
 * A licence plate written one way only, so "95gskg", "95 GS KG" and "95-GS-KG"
 * are the same plate to the uniqueness check: in capitals, and for a Dutch
 * plate with the dashes where they are on the plate itself. Dutch plates have
 * six characters, in groups where letters and digits meet; where only two
 * groups show (GSKG95), the group of four splits in two (GS-KG-95). Any other
 * plate keeps its letters and digits, without spaces or dashes.
 */
final class LicensePlate
{
    public static function normalize(?string $plate): ?string
    {
        $bare = self::bare((string) $plate);

        if ($bare === '') {
            return null;
        }

        preg_match_all('/[A-Z]+|[0-9]+/', $bare, $matches);
        $groups = $matches[0];

        if (count($groups) === 2) {
            $groups = collect($groups)->flatMap(fn (string $group) => strlen($group) === 4 ? str_split($group, 2) : [$group])->all();
        }

        return strlen($bare) === 6 && count($groups) === 3 ? implode('-', $groups) : $bare;
    }

    /** Letters and digits only, the way registers and searches take a plate. */
    public static function bare(string $plate): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $plate));
    }
}

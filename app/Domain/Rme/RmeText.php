<?php

namespace App\Domain\Rme;

use Illuminate\Support\Str;

/**
 * Free text as RME takes it: A-Z, a-z, 0-9, spaces and ( ) - , . ' _ *.
 *
 * Accents are written without them (Müller becomes Muller) and anything else
 * becomes a space, so a name with a slash still arrives readable instead of the
 * whole file being refused. RME stores everything but the kind of meetmiddel in
 * capitals, which is also how a result is matched back to what was sent.
 */
final class RmeText
{
    public static function clean(?string $text): string
    {
        $ascii = Str::ascii((string) $text);
        $allowed = preg_replace("/[^A-Za-z0-9 ()\\-,.'_*]/", ' ', $ascii);

        return trim(preg_replace('/ {2,}/', ' ', $allowed));
    }

    /** How RME holds it, for comparing what came back with what went. */
    public static function key(?string $text): string
    {
        return Str::upper(self::clean($text));
    }
}

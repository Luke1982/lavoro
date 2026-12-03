<?php

namespace App\Domain\Faults;

/**
 * Numbers as a technician types them and as the screens show them. A reading
 * may come with a decimal comma or a decimal point; with both, the point groups
 * thousands ("1.040,5").
 */
final class FaultNumber
{
    public static function parse(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = str_replace(' ', '', trim((string) $value));

        if ($text === '') {
            return null;
        }

        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = str_replace('.', '', $text);
        }

        $text = str_replace(',', '.', $text);

        return is_numeric($text) ? (float) $text : null;
    }

    /** "8.1", "1040.5": as a reading is stored, so every screen reads it back the same way. */
    public static function plain(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /** "1.000", "2,5", "12.000,25": Dutch, without trailing zeros. */
    public static function format(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 4, ',', '.'), '0'), ',');

        return $text === '-0' ? '0' : $text;
    }
}

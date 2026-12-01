<?php

namespace App\Domain\Assistant\Transcription;

/**
 * Whether speaking to the assistant can work on this installation: the driver
 * named in ASSISTANT_TRANSCRIPTION_DRIVER exists and has a key (the fake one
 * needs none). The Inspreken button is only shown when it does, and
 * tenancy:doctor says which of the two is missing when it does not.
 */
final class TranscriptionSetup
{
    public static function driverExists(): bool
    {
        return is_array(config('assistant.transcription.drivers.' . config('assistant.transcription.driver')));
    }

    public static function hasKey(): bool
    {
        $driver = (string) config('assistant.transcription.driver');

        return $driver === 'fake' || filled(config('assistant.transcription.drivers.' . $driver . '.key'));
    }

    public static function configured(): bool
    {
        return self::driverExists() && self::hasKey();
    }
}

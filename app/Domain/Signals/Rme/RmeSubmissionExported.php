<?php

namespace App\Domain\Signals\Rme;

/**
 * A keuring went into a file made by hand, for when the automatic way is stuck.
 * It is at RME once someone says the file was sent (RmeSubmissionSent).
 */
class RmeSubmissionExported extends RmeSubmissionSignal
{
    public static function key(): string
    {
        return 'rme.submission_exported';
    }

    public static function label(): string
    {
        return 'In een bestand voor WEBREB gezet';
    }

    protected function happened(): string
    {
        return 'in een bestand gezet om met de hand in WEBREB te versturen';
    }
}

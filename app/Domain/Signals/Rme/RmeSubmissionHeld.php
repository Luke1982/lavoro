<?php

namespace App\Domain\Signals\Rme;

/**
 * A keuring cannot go the way the customer reaches RME yet, and why. Raised when
 * it is held, or held for another reason, not at every round it stays held.
 */
class RmeSubmissionHeld extends RmeSubmissionSignal
{
    public static function key(): string
    {
        return 'rme.submission_held';
    }

    public static function label(): string
    {
        return 'Tegengehouden voor RME';
    }

    protected function happened(): string
    {
        return 'tegengehouden voor RME: ' . $this->submission->held_reason;
    }
}

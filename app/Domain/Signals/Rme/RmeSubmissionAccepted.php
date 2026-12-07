<?php

namespace App\Domain\Signals\Rme;

use Carbon\CarbonImmutable;

/**
 * RME took in a keuring: a new meetmiddel is registered, or a known one has its new
 * approval on record.
 */
class RmeSubmissionAccepted extends RmeSubmissionSignal
{
    public static function key(): string
    {
        return 'rme.submission_accepted';
    }

    public static function label(): string
    {
        return 'Verwerkt door RME';
    }

    protected function happened(): string
    {
        return 'verwerkt door RME';
    }

    public function activityDescription(): ?string
    {
        $expires_on = $this->submission->sentRecord()?->expires_on;

        return parent::activityDescription()
            . ($expires_on ? ', goedgekeurd tot ' . CarbonImmutable::parse($expires_on)->format('d-m-Y') : '');
    }
}

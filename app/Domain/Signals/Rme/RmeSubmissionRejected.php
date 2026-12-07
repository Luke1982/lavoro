<?php

namespace App\Domain\Signals\Rme;

/**
 * RME refused a keuring, with its reason. It waits on the RME page for someone to
 * put it right and offer it again.
 */
class RmeSubmissionRejected extends RmeSubmissionSignal
{
    public static function key(): string
    {
        return 'rme.submission_rejected';
    }

    public static function label(): string
    {
        return 'Geweigerd door RME';
    }

    protected function happened(): string
    {
        return 'geweigerd door RME';
    }

    public function activityDescription(): ?string
    {
        return parent::activityDescription()
            . ($this->submission->result_message ? ': ' . $this->submission->result_message : '');
    }
}

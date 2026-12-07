<?php

namespace App\Domain\Signals\Rme;

/**
 * A finished keuring RME has to hear about joined the queue, with the day it is due.
 */
class RmeSubmissionQueued extends RmeSubmissionSignal
{
    public static function key(): string
    {
        return 'rme.submission_queued';
    }

    public static function label(): string
    {
        return 'In de wachtrij voor RME';
    }

    protected function happened(): string
    {
        return 'in de wachtrij voor RME' . ($this->submission->due_on ? ', uiterlijk ' . $this->submission->due_on->format('d-m-Y') : '');
    }
}

<?php

namespace App\Domain\Signals\Rme;

/**
 * Someone put a held or refused keuring back in the queue.
 */
class RmeSubmissionRetried extends RmeSubmissionSignal
{
    public static function key(): string
    {
        return 'rme.submission_retried';
    }

    public static function label(): string
    {
        return 'Opnieuw aangeboden aan RME';
    }

    protected function happened(): string
    {
        return 'opnieuw aangeboden aan RME';
    }
}

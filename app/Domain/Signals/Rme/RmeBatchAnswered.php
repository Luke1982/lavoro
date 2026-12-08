<?php

namespace App\Domain\Signals\Rme;

use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeReport;

/** RME's report on a file came in and was applied: what it said, in one sentence. */
class RmeBatchAnswered extends RmeBatchSignal
{
    public function __construct(RmeBatch $batch, public RmeReport $report)
    {
        parent::__construct($batch);
    }

    public static function key(): string
    {
        return 'rme.batch_answered';
    }

    public static function label(): string
    {
        return 'Verslag van RME';
    }

    protected function happened(): string
    {
        return 'beantwoord door RME in verslag ' . $this->report->remote_name . ': ' . $this->report->summary;
    }
}

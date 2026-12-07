<?php

namespace App\Domain\Signals\Rme;

use App\Domain\Rme\Data\Report;
use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\WordsItsNotification;
use App\Models\Rme\RmeReport;
use App\Support\Counted;
use Illuminate\Database\Eloquent\Model;

/**
 * An answer from RME that is not all good news: the file was rejected, keuringen
 * in it were refused, it could not be read, or it belongs to no file Lavoro sent.
 * One per answer, for whoever subscribed; every refused keuring is also told on
 * its own machine (RmeSubmissionRejected), so this one writes no activity of its own.
 */
class RmeReportFoundErrors extends BaseSignal implements WordsItsNotification
{
    public function __construct(public RmeReport $report, public int $refused)
    {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'rme.report_errors';
    }

    public static function label(): string
    {
        return 'Fouten in verslag van RME';
    }

    public function subject(): Model
    {
        return $this->report;
    }

    public function activityDescription(): ?string
    {
        return null;
    }

    public function notificationTitle(): string
    {
        return match (true) {
            $this->report->kind === Report::REJECTION => 'RME keurde een bestand af',
            $this->refused > 0 => 'RME weigerde ' . Counted::of($this->refused, 'keuring', 'keuringen'),
            default => 'Verslag van RME niet verwerkt',
        };
    }

    public function notificationBody(): string
    {
        return $this->report->remote_name . ': ' . $this->report->summary;
    }
}

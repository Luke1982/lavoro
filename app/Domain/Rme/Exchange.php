<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Data\Report;
use App\Exceptions\Refusal;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeSetting;
use App\Models\User;

/**
 * The daily round with RME, also run from the button on the RME page.
 *
 * First the answers: RDW processes files after hours, so this morning's round
 * fetches what yesterday's sent. Each is stored and applied before RME is told it
 * arrived, so an answer is never confirmed and then lost. Then today's files.
 *
 * What went wrong is kept on the settings and shown on the page, not only in a log:
 * a missed day matters when RME has to hear about a keuring within ten working days.
 */
final class Exchange
{
    public function __construct(
        private ReportApplier $applier = new ReportApplier,
        private Batcher $batcher = new Batcher,
    ) {}

    /** @return array{reports: int, batches: array<int, RmeBatch>} */
    public function run(?User $by = null): array
    {
        $settings = RmeSetting::current();

        try {
            $gateway = Gateways::for($settings);
            $reports = 0;

            foreach ($gateway->collect() as $report) {
                $stored = $this->applier->apply($report);

                if ($report->kind !== Report::UNREADABLE && $stored->acknowledged_at === null) {
                    $gateway->acknowledge($report);
                    $stored->update(['acknowledged_at' => now()]);
                }

                $reports++;
            }

            $batches = $this->batcher->run($gateway, $settings, $by);

            $settings->update(['last_exchange_at' => now(), 'last_exchange_error' => null]);

            return ['reports' => $reports, 'batches' => $batches];
        } catch (Refusal $e) {
            $settings->update(['last_exchange_at' => now(), 'last_exchange_error' => $e->getMessage()]);

            throw $e;
        }
    }
}

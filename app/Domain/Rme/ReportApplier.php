<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Data\RecordOutcome;
use App\Domain\Rme\Data\Report;
use App\Domain\Signals\Rme\RmeBatchAnswered;
use App\Domain\Signals\Rme\RmeReportFoundErrors;
use App\Domain\Signals\Rme\RmeSubmissionAccepted;
use App\Domain\Signals\Rme\RmeSubmissionRejected;
use App\Domain\Signals\Signals;
use App\Models\Rme\RmeAsset;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeReport;
use App\Models\Rme\RmeSubmission;
use App\Support\Counted;
use Illuminate\Support\Facades\DB;

/**
 * Puts RME's answer where it belongs: on the file it answers (by its verwerkingscode)
 * and on each keuring in it (by merk, type and serienummer, as RME names them).
 *
 * A keuring taken in is done; a meetmiddel registered that way is from then on one
 * RME knows, so its next keuring only reports a result. A keuring refused keeps
 * RME's reason and waits for someone to put it right and offer it again. A file
 * rejected as a whole refuses every keuring in it with the same reason.
 *
 * The same answer fetched twice (it was stored but not confirmed at RME) is applied
 * once.
 */
final class ReportApplier
{
    public function apply(Report $report): RmeReport
    {
        $known = RmeReport::query()->where('remote_name', $report->remote_name)->first();

        if ($known !== null) {
            return $known;
        }

        return DB::transaction(fn () => Signals::asBatch(function () use ($report) {
            $batch = $this->batchFor($report);

            $stored = RmeReport::create([
                'rme_batch_id' => $batch?->id,
                'kind' => $report->kind,
                'remote_name' => $report->remote_name,
                'process' => $report->process,
                'reference' => $report->reference,
                'contents' => $report->contents,
                'outcomes' => array_map(fn (RecordOutcome $outcome) => [
                    'brand' => $outcome->identity->brand,
                    'type' => $outcome->identity->type,
                    'serial_number' => $outcome->identity->fullSerial(),
                    'accepted' => $outcome->accepted,
                    'message' => $outcome->message,
                ], $report->outcomes),
            ]);

            $summary = match (true) {
                $report->kind === Report::UNREADABLE => 'Onleesbaar: ' . $report->rejection,
                $batch === null => 'Hoort bij geen bestand dat Lavoro verstuurde'
                    . ($report->reference ? ' (verwerkingscode ' . $report->reference . ')' : '') . '.',
                $report->isRejection() => $this->rejectBatch($batch, (string) $report->rejection),
                default => $this->process($batch, $report->outcomes),
            };

            $stored->update(['summary' => $summary]);

            if ($batch !== null && $report->kind !== Report::UNREADABLE) {
                Signals::dispatch(new RmeBatchAnswered($batch, $stored));
            }

            if ($stored->hasErrors()) {
                Signals::dispatch(new RmeReportFoundErrors(
                    $stored,
                    count(array_filter($report->outcomes, fn (RecordOutcome $outcome) => !$outcome->accepted)),
                ));
            }

            return $stored;
        }));
    }

    private function batchFor(Report $report): ?RmeBatch
    {
        if ($report->reference === null) {
            return null;
        }

        return RmeBatch::query()
            ->where('reference', $report->reference)
            ->when($report->process, fn ($query, $process) => $query->where('process', $process))
            ->latest('id')
            ->first();
    }

    private function rejectBatch(RmeBatch $batch, string $reason): string
    {
        $refused = 0;

        foreach ($batch->submissions()->where('status', RmeSubmission::SENT)->get() as $submission) {
            $this->refuse($submission, $reason);
            $refused++;
        }

        $batch->update(['status' => RmeBatch::REJECTED, 'error' => $reason, 'sent_at' => $batch->sent_at ?? now()]);

        return 'Bestand afgekeurd: ' . $reason . ' (' . Counted::of($refused, 'keuring', 'keuringen') . ').';
    }

    /** @param  array<int, RecordOutcome>  $outcomes */
    private function process(RmeBatch $batch, array $outcomes): string
    {
        $by_identity = [];
        $by_serial = [];

        foreach ($outcomes as $outcome) {
            $by_identity[$outcome->identity->key()] = $outcome;
            $by_serial[$outcome->identity->serialKey()][] = $outcome;
        }

        $accepted = 0;
        $refused = 0;

        foreach ($batch->submissions()->where('status', RmeSubmission::SENT)->get() as $submission) {
            $identity = $submission->sentRecord()?->identity();

            if ($identity === null) {
                continue;
            }

            $outcome = $by_identity[$identity->key()]
                ?? (count($by_serial[$identity->serialKey()] ?? []) === 1 ? $by_serial[$identity->serialKey()][0] : null);

            if ($outcome === null) {
                continue;
            }

            if ($outcome->accepted) {
                $this->accept($submission);
                $accepted++;
            } else {
                $this->refuse($submission, $outcome->message ?? 'RME noemde geen reden.');
                $refused++;
            }
        }

        $open = $batch->submissions()->where('status', RmeSubmission::SENT)->count();

        $batch->update(['status' => $open === 0 ? RmeBatch::PROCESSED : $batch->status, 'sent_at' => $batch->sent_at ?? now()]);

        return $accepted . ' verwerkt, ' . $refused . ' geweigerd'
            . ($open > 0 ? ', ' . $open . ' nog zonder antwoord' : '') . '.';
    }

    private function accept(RmeSubmission $submission): void
    {
        $submission->update(['status' => RmeSubmission::ACCEPTED, 'result_message' => null, 'resolved_at' => now()]);

        if ($submission->process === RmeProcess::Register && $submission->asset_id !== null) {
            $rme_asset = RmeAsset::query()->firstOrNew(['asset_id' => $submission->asset_id]);
            $rme_asset->fill(['registered_on' => now()->toDateString(), 'registered_via' => 'rme'])->save();
        }

        Signals::dispatch(new RmeSubmissionAccepted($submission));
    }

    private function refuse(RmeSubmission $submission, string $reason): void
    {
        $submission->update(['status' => RmeSubmission::REJECTED, 'result_message' => mb_strimwidth($reason, 0, 255), 'resolved_at' => now()]);

        Signals::dispatch(new RmeSubmissionRejected($submission));
    }
}

<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Contracts\RmeGateway;
use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Signals\Rme\RmeBatchExported;
use App\Domain\Signals\Rme\RmeBatchSent;
use App\Domain\Signals\Rme\RmeSubmissionExported;
use App\Domain\Signals\Rme\RmeSubmissionHeld;
use App\Domain\Signals\Rme\RmeSubmissionSent;
use App\Domain\Signals\Signals;
use App\Models\Rme\RmeBatch;
use App\Models\Rme\RmeSetting;
use App\Models\Rme\RmeSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Makes the day's batches: everything waiting that can go, one batch per process,
 * handed to whichever gateway it is given (WEBREB as a file, the RME-API one message
 * at a time, or WEBREB by hand).
 *
 * A keuring whose werkbon or machine was deleted since leaves the queue; one that
 * cannot go yet the way this gateway asks is held with its reason and tried again
 * next time. Nothing is written before the gateway has sent, so a failed send leaves
 * the queue exactly as it was for the next attempt.
 */
final class Batcher
{
    public function __construct(
        private RecordBuilder $builder = new RecordBuilder,
        private ReportApplier $applier = new ReportApplier,
        private RmeQueue $queue = new RmeQueue,
    ) {}

    /** @return array<int, RmeBatch> */
    public function run(RmeGateway $gateway, RmeSetting $settings, ?User $by = null): array
    {
        return Signals::asBatch(fn () => $this->batches($gateway, $settings, $by));
    }

    /** A file made by hand, sent in WEBREB by the person who says so. */
    public function markSent(RmeBatch $batch, User $by): void
    {
        if ($batch->status !== RmeBatch::READY) {
            return;
        }

        DB::transaction(fn () => Signals::asBatch(function () use ($batch, $by) {
            $batch->update(['status' => RmeBatch::SENT, 'sent_at' => now(), 'sent_by' => $by->id]);

            Signals::dispatch(new RmeBatchSent($batch, 'met de hand via WEBREB'));

            foreach ($batch->submissions as $submission) {
                Signals::dispatch(new RmeSubmissionSent($submission, 'met de hand via WEBREB'));
            }
        }));
    }

    /** @return array<int, RmeBatch> */
    private function batches(RmeGateway $gateway, RmeSetting $settings, ?User $by): array
    {
        $registering = RmeSubmission::query()
            ->where('status', RmeSubmission::SENT)
            ->where('process', RmeProcess::Register)
            ->pluck('asset_id')->all();

        $files = [];

        $waiting = RmeSubmission::query()->waiting()
            ->with(['serviceJob.completedBy', 'asset.product.brand'])
            ->orderBy('inspected_on')->orderBy('id')
            ->get();

        foreach ($waiting as $submission) {
            if ($submission->serviceJob === null || $submission->asset === null) {
                $this->queue->drop($submission, 'de werkbon of de machine is verwijderd');

                continue;
            }

            [$record, $reason] = $this->builder->build($submission, $registering, $gateway);

            if ($record === null) {
                $submission->update(['status' => RmeSubmission::HELD, 'held_reason' => $reason]);

                if ($submission->wasChanged()) {
                    Signals::dispatch(new RmeSubmissionHeld($submission));
                }

                continue;
            }

            if ($record->process === RmeProcess::Register) {
                $registering[] = $submission->asset_id;
            }

            $files[$record->process->value][] = [$submission, $record];
        }

        $batches = [];

        foreach ($files as $process => $lines) {
            $batches[] = $this->send($gateway, $settings, RmeProcess::from($process), $lines, $by);
        }

        return array_values(array_filter($batches));
    }

    /**
     * What went is written down before anything else happens: the batch, its
     * submissions as sent, then RME's answer when it came at once. A way that stopped
     * halfway has its reason thrown only after that, so nothing that reached RME is
     * sent twice and nothing that did not is lost.
     *
     * @param  array<int, array{0: RmeSubmission, 1: RmeRecord}>  $lines
     */
    private function send(RmeGateway $gateway, RmeSetting $settings, RmeProcess $process, array $lines, ?User $by): ?RmeBatch
    {
        $delivery = $gateway->send($process, $this->reference($process), array_column($lines, 1));
        $sent = array_slice($lines, 0, $delivery->sent);

        $batch = $sent === [] ? null : DB::transaction(function () use ($gateway, $settings, $process, $sent, $by, $delivery) {
            $batch = RmeBatch::create([
                'process' => $process,
                'gateway' => $gateway::key(),
                'environment' => $settings->environment,
                'reference' => $delivery->reference,
                'filename' => $delivery->filename,
                'contents' => $delivery->contents,
                'record_count' => count($sent),
                'status' => $delivery->delivered ? RmeBatch::SENT : RmeBatch::READY,
                'sent_at' => $delivery->delivered ? now() : null,
                'sent_by' => $delivery->delivered ? $by?->id : null,
            ]);

            foreach ($sent as [$submission, $record]) {
                $submission->update([
                    'status' => RmeSubmission::SENT,
                    'held_reason' => null,
                    'process' => $process,
                    'rme_batch_id' => $batch->id,
                    'record' => $record->toArray(),
                ]);

                Signals::dispatch($delivery->delivered
                    ? new RmeSubmissionSent($submission, 'via ' . $gateway::label())
                    : new RmeSubmissionExported($submission));
            }

            Signals::dispatch($delivery->delivered
                ? new RmeBatchSent($batch, 'via ' . $gateway::label())
                : new RmeBatchExported($batch));

            return $batch;
        });

        if ($batch !== null && $delivery->answer !== null) {
            $this->applier->apply($delivery->answer);
        }

        if ($delivery->interruption !== null) {
            throw $delivery->interruption;
        }

        return $batch?->refresh();
    }

    /**
     * The verwerkingscode: the moment the file was made, which WEBREB itself would
     * fill in, and which comes back in the name of RME's report on it.
     */
    private function reference(RmeProcess $process): string
    {
        $moment = now();

        do {
            $reference = $moment->format('YmdHis');
            $moment = $moment->addSecond();
        } while (RmeBatch::query()->where('process', $process)->where('reference', $reference)->exists());

        return $reference;
    }
}

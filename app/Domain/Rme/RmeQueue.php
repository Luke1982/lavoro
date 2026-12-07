<?php

namespace App\Domain\Rme;

use App\Domain\Signals\Rme\RmeSubmissionDropped;
use App\Domain\Signals\Rme\RmeSubmissionQueued;
use App\Domain\Signals\Rme\RmeSubmissionRetried;
use App\Domain\Signals\Signals;
use App\Models\Rme\RmeProduct;
use App\Models\Rme\RmeSetting;
use App\Models\Rme\RmeSubmission;
use App\Models\ServiceJob;
use Carbon\CarbonImmutable;

/**
 * Which keuringen RME has to hear about.
 *
 * A keuring of a meetmiddel (a machine of a product marked for RME) that ends in an
 * outcome the customer reports joins the queue when it is finished, with the day it
 * is due at RME. Opened again, or saved with an outcome that is not reported, it
 * leaves the queue, as long as it has not gone yet. Saved again with another outcome
 * after it went, it is queued once more: RME then gets the correction.
 *
 * Every step is told (RmeSubmissionQueued, -Retried, -Dropped), so the machine's
 * timeline says what became of each keuring.
 */
final class RmeQueue
{
    public function track(ServiceJob $service_job): void
    {
        $waiting = $this->waitingFor($service_job);

        if (!$this->reports($service_job)) {
            $waiting && $this->drop($waiting, 'de keuring hoort na de wijziging niet meer bij RME');

            return;
        }

        $inspected_on = CarbonImmutable::parse($service_job->completed_on);
        $values = [
            'asset_id' => $service_job->asset_id,
            'status' => RmeSubmission::PENDING,
            'held_reason' => null,
            'inspected_on' => $inspected_on->toDateString(),
            'due_on' => WorkingDays::deadlineFor($inspected_on)->toDateString(),
        ];

        $submission = $waiting ?? new RmeSubmission(['service_job_id' => $service_job->id]);
        $submission->fill($values)->save();

        if ($submission->wasRecentlyCreated || $submission->wasChanged(['status', 'due_on'])) {
            Signals::dispatch(new RmeSubmissionQueued($submission));
        }
    }

    public function withdraw(ServiceJob $service_job): void
    {
        $waiting = $this->waitingFor($service_job);

        $waiting && $this->drop($waiting, 'de keuring is heropend');
    }

    /** A held or refused keuring back in the queue, for the next round. */
    public function retry(RmeSubmission $submission): void
    {
        if (!in_array($submission->status, [RmeSubmission::HELD, RmeSubmission::REJECTED], true)) {
            return;
        }

        $submission->update([
            'status' => RmeSubmission::PENDING,
            'held_reason' => null,
            'result_message' => null,
            'resolved_at' => null,
            'rme_batch_id' => null,
            'process' => null,
            'record' => null,
        ]);

        Signals::dispatch(new RmeSubmissionRetried($submission));
    }

    /** A keuring that has not reached RME leaves the queue; $why when it was not someone's choice. */
    public function drop(RmeSubmission $submission, ?string $why = null): void
    {
        if (!in_array($submission->status, [...RmeSubmission::WAITING, RmeSubmission::REJECTED], true)) {
            return;
        }

        Signals::dispatch(new RmeSubmissionDropped($submission, $why));

        $submission->delete();
    }

    private function reports(ServiceJob $service_job): bool
    {
        return $service_job->completed_on !== null
            && $service_job->asset !== null
            && RmeSetting::current()->reports($service_job->outcome)
            && RmeProduct::query()->where('product_id', $service_job->asset->product_id)->exists();
    }

    private function waitingFor(ServiceJob $service_job): ?RmeSubmission
    {
        return RmeSubmission::query()
            ->where('service_job_id', $service_job->id)
            ->waiting()
            ->first();
    }
}

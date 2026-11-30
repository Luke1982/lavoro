<?php

namespace App\Actions\Tasks;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Tasks\TaskCancelled;
use App\Exceptions\Refusal;
use App\Models\ServiceOrderTaskInstance;

/**
 * Cancels a werkbon taak with the reason why, so the werkbon can close without it.
 * The cancel button on a taak and copying a werkbon both cancel here.
 */
class CancelTaskInstanceAction
{
    public function execute(ServiceOrderTaskInstance $instance, string $reason): void
    {
        throw_if($instance->is_complete, Refusal::class, 'Voltooide taken kunnen niet worden geannuleerd.');

        $instance->update([
            'is_cancelled' => true,
            'cancellation_reason' => $reason,
        ]);

        $instance->loadMissing('serviceOrder');

        Signals::dispatch(new TaskCancelled(
            $instance->serviceOrder,
            $instance,
            $instance->timelineTitle(),
            $instance->cancellation_reason,
        ));
    }
}

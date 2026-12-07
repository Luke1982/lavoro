<?php

namespace App\Listeners\Rme;

use App\Domain\Rme\RmeQueue;
use App\Domain\Signals\ServiceOrders\ServiceJobCompleted;
use App\Domain\Signals\ServiceOrders\ServiceJobReopened;
use App\Policies\Rme\RmeSettingPolicy;

/**
 * A finished keuring of a meetmiddel goes on RME's queue; one opened again comes
 * off it, as long as it has not gone yet. Only for a customer with the rme module:
 * nobody else has its tables.
 *
 * In the same transaction as the keuring, so a keuring is never finished without
 * its place in the queue. RME has to hear about it within ten working days.
 */
class QueueKeuringForRme
{
    public function __construct(private RmeQueue $queue) {}

    public function handleCompleted(ServiceJobCompleted $signal): void
    {
        if (RmeSettingPolicy::licensed() && $signal->isNews()) {
            $this->queue->track($signal->service_job);
        }
    }

    public function handleReopened(ServiceJobReopened $signal): void
    {
        if (RmeSettingPolicy::licensed()) {
            $this->queue->withdraw($signal->service_job);
        }
    }
}

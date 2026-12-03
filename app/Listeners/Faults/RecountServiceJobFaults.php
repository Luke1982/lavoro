<?php

namespace App\Listeners\Faults;

use App\Domain\Faults\ServiceJobFaults;
use App\Domain\Signals\ServiceOrders\ServiceCheckResultChanged;

/**
 * A reading changed, so the keuring's count of readings outside their maximum
 * fault may have too. Written in the same transaction as the reading.
 */
class RecountServiceJobFaults
{
    public function __construct(private readonly ServiceJobFaults $faults) {}

    public function handle(ServiceCheckResultChanged $signal): void
    {
        $job = $signal->check_instance->serviceJob;

        if ($job !== null) {
            $this->faults->recount($job);
        }
    }
}

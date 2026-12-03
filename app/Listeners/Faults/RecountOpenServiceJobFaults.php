<?php

namespace App\Listeners\Faults;

use App\Domain\Signals\Faults\FaultSetChanged;
use App\Jobs\RecountServiceJobFaultsJob;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** New faults for some product types: their open keuringen are judged again, in the background. */
class RecountOpenServiceJobFaults implements ShouldHandleEventsAfterCommit
{
    public function handle(FaultSetChanged $signal): void
    {
        if ($signal->product_type_ids === []) {
            return;
        }

        RecountServiceJobFaultsJob::dispatch(array_values(array_unique($signal->product_type_ids)));
    }
}

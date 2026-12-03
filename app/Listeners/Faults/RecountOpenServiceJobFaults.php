<?php

namespace App\Listeners\Faults;

use App\Domain\Signals\Faults\FaultSetChanged;
use App\Domain\Signals\Faults\NominalChanged;
use App\Jobs\RecountServiceJobFaultsJob;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** New faults for some product types or products: their open keuringen are judged again, in the background. */
class RecountOpenServiceJobFaults implements ShouldHandleEventsAfterCommit
{
    public function handleSetChanged(FaultSetChanged $signal): void
    {
        $this->recount($signal->product_type_ids, $signal->product_ids);
    }

    public function handleNominalChanged(NominalChanged $signal): void
    {
        $this->recount($signal->service_check->productTypes()->pluck('product_types.id')->all(), []);
    }

    /**
     * @param  array<int, int>  $product_type_ids
     * @param  array<int, int>  $product_ids
     */
    private function recount(array $product_type_ids, array $product_ids): void
    {
        if ($product_type_ids === [] && $product_ids === []) {
            return;
        }

        RecountServiceJobFaultsJob::dispatch(array_values(array_unique($product_type_ids)), array_values(array_unique($product_ids)));
    }
}

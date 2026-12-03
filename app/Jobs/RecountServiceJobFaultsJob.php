<?php

namespace App\Jobs;

use App\Domain\Faults\ServiceJobFaults;
use App\Models\ServiceJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Works out again how many readings fall outside their maximum fault, for every
 * open keuring of some product types and single products. Finished keuringen
 * keep the count they were closed with: they were judged on the faults of that day.
 */
class RecountServiceJobFaultsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, int>  $product_type_ids
     * @param  array<int, int>  $product_ids
     */
    public function __construct(public array $product_type_ids, public array $product_ids = []) {}

    public function handle(ServiceJobFaults $faults): void
    {
        ServiceJob::query()
            ->whereNull('completed_on')
            ->whereHas('asset.product', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereIn('product_type_id', $this->product_type_ids)
                ->orWhereIn('products.id', $this->product_ids)))
            ->chunkById(100, function ($jobs) use ($faults) {
                foreach ($jobs as $job) {
                    $faults->recount($job);
                }
            });
    }
}

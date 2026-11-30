<?php

namespace App\Actions\Tasks;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Tasks\TaskAssetsRemoved;
use App\Models\Asset;
use App\Models\ServiceOrderTaskInstance;
use Illuminate\Support\Facades\DB;

/**
 * Takes machines a werkbon taak registered off the customer again, for a taak that is
 * reopened because it was closed too soon or with the wrong machines.
 *
 * A bundle machine goes with the parts the taak hung under it: they were delivered as
 * one, and a part without its bundle has no customer to belong to. Each machine is
 * deleted the way the machine screen deletes it, so its keuringen, storingen and
 * contract lines go along and are each told.
 */
class RemoveTaskAssetsAction
{
    /**
     * @param  array<int, int>  $asset_ids  Machines of this taak; anything else is ignored.
     */
    public function execute(ServiceOrderTaskInstance $instance, array $asset_ids): void
    {
        if ($asset_ids === []) {
            return;
        }

        $instance->loadMissing('serviceOrder.customer');

        $machines = $instance->assets()->with('product.brand')->get();
        $picked = $machines->whereIn('id', $asset_ids);
        $chosen = $picked->merge($machines->whereIn('parent_asset_id', $picked->pluck('id')))->sortBy('id');

        if ($chosen->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($instance, $chosen) {
            $chosen
                ->reject(fn (Asset $machine) => $chosen->contains('id', $machine->parent_asset_id))
                ->each(fn (Asset $machine) => $machine->delete());

            Signals::dispatch(new TaskAssetsRemoved(
                $instance->serviceOrder,
                $instance,
                $instance->timelineTitle(),
                $chosen->map(fn (Asset $machine) => $machine->historyLabel())->values()->all(),
            ));
        });

        $instance->unsetRelation('assets');
    }
}

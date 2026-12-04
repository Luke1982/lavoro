<?php

namespace App\Actions\ServiceOrders;

use App\Domain\Signals\ServiceOrders\ServiceOrderLeadChanged;
use App\Domain\Signals\Signals;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Makes one monteur the one who carries the werkbon, or nobody. A werkbon has
 * at most one lead: whoever was lead before steps down in the same move. The
 * werkbon is locked meanwhile, so two people choosing at once cannot leave two.
 */
class ChooseServiceOrderLeadAction
{
    public function execute(ServiceOrder $service_order, ?User $lead, ?string $reason = null): void
    {
        DB::transaction(function () use ($service_order, $lead, $reason) {
            $service_order->newQuery()->lockForUpdate()->find($service_order->getKey());

            $previous = $service_order->lead();

            if ($previous?->id === $lead?->id) {
                return;
            }

            $service_order->leads()->sync($lead ? [$lead->id] : []);

            Signals::dispatch(new ServiceOrderLeadChanged(
                $service_order,
                $previous?->id,
                $previous?->name,
                $lead?->id,
                $lead?->name,
                $reason,
            ));
        });
    }
}

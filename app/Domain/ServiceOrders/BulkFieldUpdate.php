<?php

namespace App\Domain\ServiceOrders;

use App\Actions\ServiceOrders\UpdateServiceOrderAction;
use App\Domain\Signals\Signals;
use App\Models\ServiceOrder;
use Illuminate\Support\Facades\DB;

/**
 * Writes the same fields onto a selection of werkbonnen, each one through the
 * update its own page uses, so a factuurnummer filled in here moves it to the
 * invoiced fase just the same. A gesloten werkbon keeps its type: its own page
 * does not offer to change it either.
 */
class BulkFieldUpdate
{
    public function __construct(private readonly UpdateServiceOrderAction $update) {}

    /**
     * @param  array<int, int>  $service_order_ids
     * @param  array<string, mixed>  $fields
     * @return int How many gesloten werkbonnen kept their type.
     */
    public function apply(array $service_order_ids, array $fields): int
    {
        return Signals::asBatch(fn () => DB::transaction(fn () => ServiceOrder::whereIn('id', $service_order_ids)
            ->get()
            ->sum(fn (ServiceOrder $service_order) => $this->updateOne($service_order, $fields))));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return int 1 when this werkbon kept its type, else 0.
     */
    private function updateOne(ServiceOrder $service_order, array $fields): int
    {
        $keeps_type = $service_order->is_closed && array_key_exists('type', $fields);
        $own_fields = $keeps_type ? array_diff_key($fields, ['type' => true]) : $fields;

        if ($own_fields !== []) {
            $this->update->handle($service_order, $own_fields);
        }

        return (int) $keeps_type;
    }

    /** What the person who changed them reads about the werkbonnen that kept their type. */
    public static function summary(int $kept_type): string
    {
        return match ($kept_type) {
            0 => '',
            1 => '1 gesloten werkbon hield zijn type.',
            default => $kept_type . ' gesloten werkbonnen hielden hun type.',
        };
    }
}

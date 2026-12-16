<?php

namespace App\Domain\Products;

use App\Models\ServiceOrder;
use App\Models\ServiceOrderTaskInstance;
use App\Models\User;
use App\Services\TaskInstanceBundleService;
use Illuminate\Support\Collection;

/**
 * The open tasks that deliver a product, on the open werkbonnen this person is
 * planned for (ServiceOrder::workedOnBy) and that they see (seenBy). A task
 * delivers its own product and, for a bundle, every part of it. Scanning a
 * product asks this, to offer the task it is meant for.
 */
class ProductDeliveries
{
    public function __construct(private TaskInstanceBundleService $bundles) {}

    /**
     * @return Collection<int, array{task_id: int, task: string, service_order_id: int,
     *                               service_order: string, customer: ?string, product_ids: array<int, int>}>
     */
    public function for(User $user): Collection
    {
        return ServiceOrderTaskInstance::query()
            ->whereIn('service_order_id', ServiceOrder::workedOnBy($user)->select('service_orders.id'))
            ->seenBy($user)
            ->where('is_complete', false)
            ->where('is_cancelled', false)
            ->whereNotNull('product_id')
            ->with(['product.productables.childProduct', 'productables', 'serviceOrder.customer', 'serviceOrderTask'])
            ->orderBy('service_order_id')
            ->orderBy('id')
            ->get()
            ->map(fn (ServiceOrderTaskInstance $task) => [
                'task_id' => $task->id,
                'task' => $task->timelineTitle(),
                'service_order_id' => $task->service_order_id,
                'service_order' => $task->serviceOrder->number,
                'customer' => $task->serviceOrder->customer?->name,
                'product_ids' => $this->bundles->parts($task)
                    ->map(fn (array $part) => $part['product']->id)
                    ->prepend($task->product_id)
                    ->unique()
                    ->values()
                    ->all(),
            ]);
    }

    /**
     * Every product these tasks deliver, each once.
     *
     * @param  Collection<int, array<string, mixed>>  $deliveries
     * @return array<int, int>
     */
    public static function productIds(Collection $deliveries): array
    {
        return $deliveries->pluck('product_ids')->flatten()->unique()->values()->all();
    }

    /**
     * Only the tasks that deliver this product.
     *
     * @param  Collection<int, array<string, mixed>>  $deliveries
     * @return array<int, array<string, mixed>>
     */
    public static function of(Collection $deliveries, int $product_id): array
    {
        return $deliveries
            ->filter(fn (array $delivery) => in_array($product_id, $delivery['product_ids'], true))
            ->values()
            ->all();
    }
}

<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Product;
use App\Models\Productable;
use App\Models\ServiceOrderTaskInstance;
use Illuminate\Support\Collection;

/**
 * The bundle side of a werkbon taak: what a bundle taak is made of, and the machines
 * that carry it.
 *
 * A taak for a bundle delivers one machine per bundle it sells — the bundle itself, which
 * carries no serial — with the parts hanging underneath it. That container is created the
 * moment the first part of it is registered, so a taak that is never worked on leaves no
 * machines behind at the customer.
 *
 * A bundle takes its composition from the product, except for the parts whose aantal is
 * flex: one omvormer with however many panelen this roof takes, and the optional parts,
 * which come only when ticked on the taak. Those are settled per taak and live on the
 * taak as productables of its own.
 */
class TaskInstanceBundleService
{
    /**
     * What one bundle of this taak consists of, in the order the product lists its parts.
     * Only a bundle delivers its parts as machines of their own; for any other product
     * the parts that come along are read through deliveredParts().
     *
     * @return Collection<int, array{product: Product, quantity: int, productable: Productable}>
     */
    public function parts(ServiceOrderTaskInstance $instance): Collection
    {
        return $instance->product?->bundle ? $this->deliveredParts($instance) : collect();
    }

    /**
     * The parts of the taak's product that come along with each unit it delivers. A
     * verplicht part with a fixed aantal comes with that many. A part whose aantal is
     * flex in a bundle comes with whatever was filled in on the taak, and an optional
     * part only when it was ticked on the taak; either drops out when the taak has
     * nothing for it. Outside a bundle an aantal is never flex: a verplicht part comes
     * with the number the product gives it.
     *
     * @return Collection<int, array{product: Product, quantity: int, productable: Productable}>
     */
    public function deliveredParts(ServiceOrderTaskInstance $instance): Collection
    {
        $product = $instance->product;

        if (!$product) {
            return collect();
        }

        $filled_in = $instance->productables->keyBy(fn (Productable $chosen) => (int) $chosen->product_id);

        return $product->productables
            ->filter(fn (Productable $productable) => $productable->childProduct !== null)
            ->map(fn (Productable $productable) => [
                'product' => $productable->childProduct,
                'quantity' => self::decidedOnTask($product, $productable)
                    ? (int) ($filled_in->get((int) $productable->productable_id)?->quantity ?? 0)
                    : max(1, (int) ($productable->quantity ?? 1)),
                'productable' => $productable,
            ])
            ->filter(fn (array $part) => $part['quantity'] > 0)
            ->values();
    }

    /** Whether a part's aantal is settled per taak rather than by the product. */
    public static function decidedOnTask(Product $product, Productable $part): bool
    {
        return !$part->is_required || ($product->bundle && $part->flex_quantity);
    }

    /**
     * The optional parts a taak for this product is asked about: whether they come along,
     * with the aantal the product gives them. An optional flex part of a bundle is asked
     * for its aantal instead, with the other flex parts.
     *
     * @return Collection<int, Productable>
     */
    public static function optionalParts(?Product $product): Collection
    {
        if (!$product) {
            return collect();
        }

        return $product->productables
            ->filter(fn (Productable $part) => $part->childProduct !== null
                && !$part->is_required
                && !($product->bundle && $part->flex_quantity))
            ->keyBy(fn (Productable $part) => (int) $part->productable_id);
    }

    /**
     * The bundle machines this taak has produced so far, oldest first. Their position in
     * this list is the index the serial drawer and its validation address them by, so it
     * only ever grows: containers are added at the end and never reordered.
     *
     * @return Collection<int, Asset>
     */
    public function containers(ServiceOrderTaskInstance $instance): Collection
    {
        if (!$instance->product?->bundle) {
            return collect();
        }

        return $instance->assets
            ->whereNull('parent_asset_id')
            ->sortBy('id')
            ->values();
    }

    /**
     * The machines of one product registered under one bundle machine, oldest first.
     *
     * @return Collection<int, Asset>
     */
    public function partsOf(ServiceOrderTaskInstance $instance, ?Asset $container, int $product_id): Collection
    {
        if (!$container) {
            return collect();
        }

        return $this->childrenOf($instance, $container)
            ->where('product_id', $product_id)
            ->sortBy('id')
            ->values();
    }

    /**
     * Brings the taak up to one bundle machine per sold bundle. Called just before parts
     * are registered, so the containers exist by the time a part needs a parent.
     *
     * @return Collection<int, Asset>
     */
    public function ensureContainers(ServiceOrderTaskInstance $instance): Collection
    {
        $product = $instance->product;

        if (!$product?->bundle) {
            return collect();
        }

        $instance->loadMissing('serviceOrder');

        $existing = $this->containers($instance);
        $wanted = max(1, (int) ($instance->quantity ?? 1));

        if ($existing->count() >= $wanted) {
            return $existing;
        }

        for ($index = $existing->count(); $index < $wanted; $index++) {
            Asset::create([
                'customer_id' => $instance->serviceOrder->customer_id,
                'product_id' => $product->id,
                'service_order_task_instance_id' => $instance->id,
                'serial_number' => null,
                'date_in_service' => now()->toDateString(),
                'next_service_date' => now()->addDays($product->effectiveCertificateDays())->toDateString(),
            ]);
        }

        $instance->load('assets');

        return $this->containers($instance);
    }

    /**
     * Drops the bundle machines that a lowered aantal no longer sells. Only the empty ones
     * go — a container with parts under it stands for machines at the customer, which is
     * why lowering the aantal past it is refused rather than cleaned up.
     */
    public function pruneEmptyContainers(ServiceOrderTaskInstance $instance): void
    {
        if (!$instance->product?->bundle) {
            return;
        }

        $wanted = max(1, (int) ($instance->quantity ?? 1));

        $stale = $this->containers($instance)
            ->slice($wanted)
            ->filter(fn (Asset $container) => $this->childrenOf($instance, $container)->isEmpty());

        if ($stale->isEmpty()) {
            return;
        }

        $stale->each->delete();
        $instance->load('assets');
    }

    /**
     * How many bundles of this taak are already spoken for: everything up to and including
     * the last container that carries a part. The aantal can never drop below it.
     */
    public function usedContainerCount(ServiceOrderTaskInstance $instance): int
    {
        $containers = $this->containers($instance);

        for ($index = $containers->count() - 1; $index >= 0; $index--) {
            if ($this->childrenOf($instance, $containers[$index])->isNotEmpty()) {
                return $index + 1;
            }
        }

        return 0;
    }

    /**
     * @return Collection<int, Asset>
     */
    private function childrenOf(ServiceOrderTaskInstance $instance, Asset $container): Collection
    {
        return $instance->assets->where('parent_asset_id', $container->id);
    }
}

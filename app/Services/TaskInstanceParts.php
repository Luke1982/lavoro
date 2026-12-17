<?php

namespace App\Services;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Tasks\TaskBundleQuantitiesChanged;
use App\Models\ServiceOrderTaskInstance;

/**
 * What a werkbon taak settles about the parts of its product: the aantallen of the
 * bundle parts that leave theirs open, one omvormer with however many panelen this
 * roof takes, and the optional parts that come along. They are productables hanging
 * off the taak instead of off a product: same relation, different owner, because
 * they are settled when the work is sold.
 */
class TaskInstanceParts
{
    /**
     * Rewrites the taak's rows as a whole. Told on the werkbon only when an existing
     * taak is edited: a new taak's own "aangemaakt" entry already stands for everything
     * it was made with.
     *
     * @param  array<int, array{product_id: int, quantity: int|float}>  $rows
     */
    public function sync(ServiceOrderTaskInstance $instance, array $rows, bool $announce = true): void
    {
        $before = $announce ? $this->quantities($instance) : [];

        $instance->productables()->delete();

        foreach ($rows as $row) {
            if ((int) $row['quantity'] < 1) {
                continue;
            }

            $instance->productables()->create([
                'product_id' => $row['product_id'],
                'quantity' => (int) $row['quantity'],
            ]);
        }

        $instance->load('productables');

        if (!$announce) {
            return;
        }

        $signal = new TaskBundleQuantitiesChanged(
            $instance->serviceOrder,
            $instance,
            $instance->timelineTitle(),
            $before,
            $this->quantities($instance),
        );

        if ($signal->changes() !== []) {
            Signals::dispatch($signal);
        }
    }

    /** @return array<int, array{name: string, quantity: int}> */
    private function quantities(ServiceOrderTaskInstance $instance): array
    {
        return $instance->productables()->with('product.brand')->get()
            ->mapWithKeys(fn ($productable) => [$productable->product_id => [
                'name' => $productable->product?->display_name ?? ('Product #' . $productable->product_id),
                'quantity' => (int) $productable->quantity,
            ]])
            ->all();
    }
}

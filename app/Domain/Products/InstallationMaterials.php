<?php

namespace App\Domain\Products;

use App\Models\Materiable;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Models\Product;
use App\Models\Productable;
use App\Models\ServiceOrderTaskInstance;
use App\Services\TaskInstanceBundleService;
use Illuminate\Support\Collection;

/**
 * What it takes to install what a werkbon taak delivers: the installation materials
 * of its product, and of every part that comes along with it, each times how many
 * of them the taak delivers.
 *
 * A material that is not needed when a given optional part comes along is left out
 * when that part comes. The parts of a part are not asked on the taak, so there only
 * the verplichte ones come along.
 */
class InstallationMaterials
{
    public function __construct(private readonly TaskInstanceBundleService $bundles) {}

    /**
     * One line per material and unit it is counted in: the same material counted
     * in two units on the product and a part stays two lines.
     *
     * @return Collection<string, array{material: Material, unit: ?MaterialUnit, quantity: float}> keyed by material and unit
     */
    public function for(ServiceOrderTaskInstance $instance): Collection
    {
        $instance->loadMissing([
            'product.installationMaterials.material.units',
            'product.productables.childProduct.installationMaterials.material.units',
            'product.productables.childProduct.productables',
            'productables',
        ]);

        $product = $instance->product;

        if (!$product) {
            return collect();
        }

        $units = max(1, (int) ($instance->quantity ?? 1));
        $parts = $this->bundles->deliveredParts($instance);
        $totals = collect();

        $this->add($totals, $product, $parts->map(fn (array $part) => (int) $part['productable']->id)->all(), $units);

        foreach ($parts as $part) {
            $coming = $part['product']->productables
                ->where('is_required', true)
                ->map(fn (Productable $row) => (int) $row->id)
                ->all();

            $this->add($totals, $part['product'], $coming, $units * $part['quantity']);
        }

        return $totals;
    }

    /**
     * @param  Collection<string, array{material: Material, unit: ?MaterialUnit, quantity: float}>  $totals
     * @param  array<int, int>  $coming_part_ids  the rows of the product's parts list that come along
     */
    private function add(Collection $totals, Product $product, array $coming_part_ids, int $times): void
    {
        $product->installationMaterials
            ->reject(fn (Materiable $row) => array_intersect($row->unlessPartIds(), $coming_part_ids) !== [])
            ->each(function (Materiable $row) use ($totals, $times) {
                $key = $row->material_id . ':' . ($row->material_unit_id ?? 'own');
                $seen = $totals->get($key);

                $totals->put($key, [
                    'material' => $row->material,
                    'unit' => $row->materialUnit(),
                    'quantity' => ($seen['quantity'] ?? 0) + $row->quantity * $times,
                ]);
            });
    }
}

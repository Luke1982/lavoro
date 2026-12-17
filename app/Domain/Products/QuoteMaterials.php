<?php

namespace App\Domain\Products;

use App\Enums\DefaultMaterialPrompts;
use App\Enums\QuoteMaterialSources;
use App\Models\Product;
use App\Models\Productable;
use Illuminate\Support\Collection;

/**
 * The materials that come along with a product on a quote, wherever they come from.
 *
 * With a list of its own, that list. Equal to the installation materials, each of
 * those, always taken along. Adjusted, the installation materials with the product's
 * own quote rows laid over them by material: a row for a material it takes to install
 * changes its quantity or how it comes along, or with "Niet meenemen" leaves it off;
 * a row for any other material is added. A row set to "Niet meenemen" never reaches a
 * quote.
 *
 * Every place that puts a product on a quote reads it here, so the product page, the
 * catalogue on the quote, the quote itself and the assistant's draft agree.
 */
class QuoteMaterials
{
    /** What reading a product's quote materials needs loaded, for a caller that loads many products at once. */
    public const RELATIONS = [
        'materialDefaults.material.usageUnit',
        'materialDefaults.material.units',
        'installationMaterials.material.usageUnit',
        'installationMaterials.material.units',
    ];

    /**
     * What a quote takes along, in order. An installation row comes as a copy that is
     * always taken along, under its own id, which is how a quote names what it chose.
     *
     * @return Collection<int, Productable>
     */
    public static function of(Product $product): Collection
    {
        return self::rows($product)
            ->reject(fn (array $row) => $row['row']->prompt === DefaultMaterialPrompts::never)
            ->pluck('row')
            ->values();
    }

    /**
     * The list as the product page shows it, with where each row comes from: its own
     * list ('own'), the installation materials ('installation'), or its own row laid
     * over one of those ('override').
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forPage(Product $product): array
    {
        $product->loadMissing(['materialDefaults.material.category', 'installationMaterials.material.category']);

        return self::rows($product)
            ->map(fn (array $row) => [...$row['row']->toMaterialDefaultOption(), ...$row['row']->materialLooks(), 'source' => $row['source']])
            ->values()
            ->all();
    }

    /** @return Collection<int, array{row: Productable, source: string}> */
    private static function rows(Product $product): Collection
    {
        $product->loadMissing(self::RELATIONS);

        $source = self::sourceOf($product);
        $own = $product->materialDefaults->map(fn (Productable $row) => ['row' => $row, 'source' => 'own']);

        if ($source === QuoteMaterialSources::own) {
            return $own;
        }

        $installation = $product->installationMaterials
            ->map(fn (Productable $row) => ['row' => self::alwaysTaken($row), 'source' => 'installation'])
            ->keyBy(fn (array $row) => (int) $row['row']->productable_id);

        if ($source === QuoteMaterialSources::installation) {
            return $installation->values();
        }

        $own = $own->keyBy(fn (array $row) => (int) $row['row']->productable_id);

        return $installation
            ->map(fn (array $row, int $material_id) => $own->has($material_id)
                ? ['row' => $own->get($material_id)['row'], 'source' => 'override']
                : $row)
            ->concat($own->diffKeys($installation))
            ->values();
    }

    public static function sourceOf(Product $product): QuoteMaterialSources
    {
        return QuoteMaterialSources::tryFrom((string) $product->quote_materials) ?? QuoteMaterialSources::own;
    }

    private static function alwaysTaken(Productable $row): Productable
    {
        $copy = clone $row;
        $copy->prompt = DefaultMaterialPrompts::always;

        return $copy;
    }
}

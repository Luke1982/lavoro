<?php

namespace App\Actions\Quotes;

use App\Domain\Signals\Products\ProductInstallationMaterialSet;
use App\Domain\Signals\Quotes\ProductMaterialDefaultSet;
use App\Domain\Signals\Signals;
use App\Enums\ProductMaterialPurposes;
use App\Models\Material;
use App\Models\Product;
use App\Models\Productable;
use App\Support\PendingChanges;

/**
 * Puts a material on one of a product's two lists, or changes how it is there.
 * On quotes: the quantity per unit, and whether it is added, asked or suggested.
 * To install it: the quantity per unit, and the optional parts of which any one
 * coming along makes it unnecessary. A save that changes nothing says nothing.
 */
class SaveProductMaterialDefaultAction
{
    private const FIELDS = ['quantity', 'material_unit_id', 'prompt', 'unless_productable_ids'];

    /** @param array{material_id?: int, quantity?: float|int|string, prompt?: string, material_unit_id?: ?int, unless_productable_ids?: ?array<int, int>} $data the validated fields */
    public function execute(
        Product $product,
        array $data,
        ?Productable $default = null,
        ProductMaterialPurposes $purpose = ProductMaterialPurposes::quote,
    ): Productable {
        $list = $purpose === ProductMaterialPurposes::installation
            ? $product->installationMaterials()
            : $product->materialDefaults();

        $default ??= new Productable([
            'product_id' => $product->id,
            'productable_type' => Material::class,
            'productable_id' => $data['material_id'],
            'purpose' => $purpose,
            'position' => (int) $list->max('position') + 1,
        ]);
        $is_new = !$default->exists;

        if (array_key_exists('unless_productable_ids', $data)) {
            $data['unless_productable_ids'] = self::partIds($data['unless_productable_ids']);
        }

        $default->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        $fields = PendingChanges::of($default, self::FIELDS);

        if ($fields === []) {
            return $default;
        }

        $default->save();

        $signal = $default->purpose === ProductMaterialPurposes::installation
            ? ProductInstallationMaterialSet::class
            : ProductMaterialDefaultSet::class;

        Signals::dispatch(new $signal(
            $product->loadMissing('brand'),
            $default->load('material'),
            $is_new,
            $fields,
        ));

        return $default;
    }

    /**
     * The parts in one order and none twice, so the same choice saves as no change.
     *
     * @param  ?array<int, int|string>  $ids
     * @return ?array<int, int>
     */
    private static function partIds(?array $ids): ?array
    {
        $ids = array_values(array_unique(array_map('intval', $ids ?? [])));
        sort($ids);

        return $ids === [] ? null : $ids;
    }
}

<?php

namespace App\Domain\Signals\Products;

use App\Domain\Signals\Quotes\ProductMaterialDefaultSet;

/**
 * A material was put on what it takes to install a product, or how changed:
 * the quantity per piece, its unit, or the optional parts of which any one
 * coming along makes it unnecessary.
 */
class ProductInstallationMaterialSet extends ProductMaterialDefaultSet
{
    protected const NOUN = 'Montagemateriaal';

    public static function key(): string
    {
        return 'product.installation_material_set';
    }

    public static function label(): string
    {
        return 'Montagemateriaal ingesteld';
    }

    protected function newDetails(): string
    {
        $unless = self::partNames($this->default->unless_productable_ids);

        return $this->perPiece()
            . ($unless ? ', niet nodig als ' . $unless . ' meekomt' : '');
    }
}

<?php

namespace App\Domain\Signals\Products;

use App\Domain\Signals\Quotes\ProductMaterialDefaultRemoved;

/**
 * A material is no longer needed to install a product. Werkbonnen that already
 * booked it keep it: they are what was planned.
 */
class ProductInstallationMaterialRemoved extends ProductMaterialDefaultRemoved
{
    protected const NOUN = 'Montagemateriaal';

    public static function key(): string
    {
        return 'product.installation_material_removed';
    }

    public static function label(): string
    {
        return 'Montagemateriaal verwijderd';
    }
}

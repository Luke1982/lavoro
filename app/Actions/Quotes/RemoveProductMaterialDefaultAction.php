<?php

namespace App\Actions\Quotes;

use App\Domain\Signals\Products\ProductInstallationMaterialRemoved;
use App\Domain\Signals\Quotes\ProductMaterialDefaultRemoved;
use App\Domain\Signals\Signals;
use App\Enums\ProductMaterialPurposes;
use App\Models\Productable;

/** Takes a material off either of a product's two lists. */
class RemoveProductMaterialDefaultAction
{
    public function execute(Productable $default): void
    {
        $default->loadMissing(['product.brand', 'material']);
        $default->delete();

        $signal = $default->purpose === ProductMaterialPurposes::installation
            ? ProductInstallationMaterialRemoved::class
            : ProductMaterialDefaultRemoved::class;

        Signals::dispatch(new $signal($default->product, $default->material->name));
    }
}

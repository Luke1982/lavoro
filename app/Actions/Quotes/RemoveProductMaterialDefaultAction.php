<?php

namespace App\Actions\Quotes;

use App\Domain\Signals\Products\ProductInstallationMaterialRemoved;
use App\Domain\Signals\Quotes\ProductMaterialDefaultRemoved;
use App\Domain\Signals\Signals;
use App\Enums\ProductMaterialPurposes;
use App\Models\Materiable;

/** Takes a material off either of a product's two lists. */
class RemoveProductMaterialDefaultAction
{
    public function execute(Materiable $default): void
    {
        $default->loadMissing(['materiable.brand', 'material']);
        $default->delete();

        $signal = $default->type === ProductMaterialPurposes::installation
            ? ProductInstallationMaterialRemoved::class
            : ProductMaterialDefaultRemoved::class;

        Signals::dispatch(new $signal($default->materiable, $default->material->name));
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\Quotes\RemoveProductMaterialDefaultAction;
use App\Actions\Quotes\SaveProductMaterialDefaultAction;
use App\Enums\ProductMaterialPurposes;
use App\Http\Requests\ProductInstallationMaterialDestroyRequest;
use App\Http\Requests\ProductInstallationMaterialStoreRequest;
use App\Http\Requests\ProductInstallationMaterialUpdateRequest;
use App\Models\Product;
use App\Models\Productable;

/**
 * The materials it takes to install a product: booked on the werkbon taak that
 * delivers it, the moment that taak is made.
 */
class ProductInstallationMaterialController extends Controller
{
    public function store(
        ProductInstallationMaterialStoreRequest $request,
        Product $product,
        SaveProductMaterialDefaultAction $save,
    ) {
        $save->execute($product, $request->validated(), purpose: ProductMaterialPurposes::installation);

        return redirect()->back()->with('success', 'Montagemateriaal toegevoegd.');
    }

    public function update(
        ProductInstallationMaterialUpdateRequest $request,
        Product $product,
        Productable $installationMaterial,
        SaveProductMaterialDefaultAction $save,
    ) {
        $save->execute($product, $request->validated(), $installationMaterial, ProductMaterialPurposes::installation);

        return redirect()->back();
    }

    public function destroy(
        ProductInstallationMaterialDestroyRequest $request,
        Product $product,
        Productable $installationMaterial,
        RemoveProductMaterialDefaultAction $remove,
    ) {
        $remove->execute($installationMaterial);

        return redirect()->back()->with('success', 'Montagemateriaal verwijderd.');
    }
}

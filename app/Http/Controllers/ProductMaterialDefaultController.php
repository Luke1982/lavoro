<?php

namespace App\Http\Controllers;

use App\Actions\Quotes\RemoveProductMaterialDefaultAction;
use App\Actions\Quotes\SaveProductMaterialDefaultAction;
use App\Http\Requests\ProductMaterialDefaultDestroyRequest;
use App\Http\Requests\ProductMaterialDefaultStoreRequest;
use App\Http\Requests\ProductMaterialDefaultUpdateRequest;
use App\Http\Requests\ProductQuoteMaterialsUpdateRequest;
use App\Models\Product;
use App\Models\Productable;

class ProductMaterialDefaultController extends Controller
{
    public function store(ProductMaterialDefaultStoreRequest $request, Product $product, SaveProductMaterialDefaultAction $save)
    {
        $save->execute($product, $request->validated());

        return redirect()->back()->with('success', 'Standaardmateriaal toegevoegd.');
    }

    /** Where the product's materials on quotes come from; the product's own history tells the change. */
    public function source(ProductQuoteMaterialsUpdateRequest $request, Product $product)
    {
        $product->update($request->validated());

        return redirect()->back();
    }

    public function update(
        ProductMaterialDefaultUpdateRequest $request,
        Product $product,
        Productable $materialDefault,
        SaveProductMaterialDefaultAction $save,
    ) {
        $save->execute($product, $request->validated(), $materialDefault);

        return redirect()->back();
    }

    public function destroy(
        ProductMaterialDefaultDestroyRequest $request,
        Product $product,
        Productable $materialDefault,
        RemoveProductMaterialDefaultAction $remove,
    ) {
        $remove->execute($materialDefault);

        return redirect()->back()->with('success', 'Standaardmateriaal verwijderd.');
    }
}

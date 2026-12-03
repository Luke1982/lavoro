<?php

namespace App\Http\Controllers;

use App\Domain\Signals\Certifications\CertificationRequirementsChanged;
use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\NameListChange;
use App\Http\Requests\CertificationRequirementsUpdateRequest;
use App\Models\Certification;
use App\Models\Product;
use App\Models\ProductType;
use Illuminate\Http\RedirectResponse;

/** Which product types and products ask for a certification on their keuringen. */
class CertificationRequirementController extends Controller
{
    public function update(CertificationRequirementsUpdateRequest $request, Certification $certification): RedirectResponse
    {
        $product_types_before = $this->productTypeNames($certification);
        $products_before = $this->productNames($certification);

        $certification->productTypes()->sync($request->validated('product_type_ids'));
        $certification->products()->sync($request->validated('product_ids'));

        $product_types = new NameListChange($product_types_before, $this->productTypeNames($certification));
        $products = new NameListChange($products_before, $this->productNames($certification));

        if (!$product_types->isEmpty() || !$products->isEmpty()) {
            Signals::dispatch(new CertificationRequirementsChanged($certification, $product_types, $products));
        }

        return back();
    }

    /** @return array<int, string> */
    private function productTypeNames(Certification $certification): array
    {
        return array_intersect_key(ProductType::pathMap(), array_flip($certification->productTypes()->pluck('product_types.id')->all()));
    }

    /** @return array<int, string> */
    private function productNames(Certification $certification): array
    {
        return $certification->products()->with('brand')->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => $product->display_name])
            ->all();
    }
}

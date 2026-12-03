<?php

namespace App\Http\Requests\Faults;

use App\Models\FaultSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A fault set's name and what it is for: product types, single products, or
 * both. A product type, and a product, is in one set at most: a keuring must
 * know which faults it is judged by. A product's own set goes ahead of its
 * product type's, so a product may be in one set while its type is in another.
 * Making one asks for creating keurpunten, changing one for changing them.
 */
class FaultSetStoreUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can($this->route('faultset') ? 'update' : 'create', FaultSet::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'product_type_ids' => ['array', 'required_without:product_ids'],
            'product_type_ids.*' => ['integer', 'distinct', 'exists:product_types,id'],
            'product_ids' => ['array', 'required_without:product_type_ids'],
            'product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $own = $this->route('faultset');
            $type_ids = $this->productTypeIds();
            $product_ids = $this->productIds();
            $taken = FaultSet::query()
                ->when($own instanceof FaultSet, fn ($query) => $query->whereKeyNot($own->id))
                ->where(fn ($query) => $query
                    ->whereHas('productTypes', fn ($types) => $types->whereIn('product_types.id', $type_ids))
                    ->orWhereHas('products', fn ($products) => $products->whereIn('products.id', $product_ids)))
                ->with(['productTypes:id,name', 'products.brand'])
                ->get();

            foreach ($taken as $set) {
                foreach ($set->productTypes->whereIn('id', $type_ids) as $type) {
                    $validator->errors()->add(
                        'product_type_ids',
                        $type->name . ' staat al in de set ‘' . $set->name . '’. Een producttype heeft één set.',
                    );
                }

                foreach ($set->products->whereIn('id', $product_ids) as $product) {
                    $validator->errors()->add(
                        'product_ids',
                        $product->display_name . ' staat al in de set ‘' . $set->name . '’. Een product heeft één set.',
                    );
                }
            }
        }];
    }

    /** @return array<int, int> */
    public function productTypeIds(): array
    {
        return array_map('intval', $this->validated('product_type_ids', []));
    }

    /** @return array<int, int> */
    public function productIds(): array
    {
        return array_map('intval', $this->validated('product_ids', []));
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Geef de set een naam.',
            'name.max' => 'De naam is hooguit 100 tekens.',
            'product_type_ids.required_without' => 'Kies minstens één producttype of product.',
            'product_ids.required_without' => 'Kies minstens één producttype of product.',
        ];
    }
}

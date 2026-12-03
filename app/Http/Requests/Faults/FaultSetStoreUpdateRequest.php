<?php

namespace App\Http\Requests\Faults;

use App\Models\FaultSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A fault set's name and the product types it is for. A product type is in one
 * set at most: a keuring must know which faults it is judged by. Making one
 * asks for creating keurpunten, changing one for changing them.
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
            'product_type_ids' => ['required', 'array', 'min:1'],
            'product_type_ids.*' => ['integer', 'distinct', 'exists:product_types,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $own = $this->route('faultset');
            $taken = FaultSet::query()
                ->when($own instanceof FaultSet, fn ($query) => $query->whereKeyNot($own->id))
                ->whereHas('productTypes', fn ($query) => $query->whereIn('product_types.id', $this->input('product_type_ids')))
                ->with('productTypes:id,name')
                ->get();

            foreach ($taken as $set) {
                foreach ($set->productTypes->whereIn('id', $this->input('product_type_ids')) as $type) {
                    $validator->errors()->add(
                        'product_type_ids',
                        $type->name . ' staat al in de set ‘' . $set->name . '’. Een producttype heeft één set.',
                    );
                }
            }
        }];
    }

    /** @return array<int, int> */
    public function productTypeIds(): array
    {
        return array_map('intval', $this->validated('product_type_ids'));
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Geef de set een naam.',
            'name.max' => 'De naam is hooguit 100 tekens.',
            'product_type_ids.required' => 'Kies minstens één producttype.',
            'product_type_ids.min' => 'Kies minstens één producttype.',
        ];
    }
}

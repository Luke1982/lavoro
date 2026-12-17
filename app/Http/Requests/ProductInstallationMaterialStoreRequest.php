<?php

namespace App\Http\Requests;

use App\Enums\ProductMaterialPurposes;
use App\Http\Requests\Concerns\ValidatesInstallationMaterial;
use App\Http\Requests\Concerns\ValidatesMaterialQuantity;
use App\Models\Material;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductInstallationMaterialStoreRequest extends FormRequest
{
    use ValidatesInstallationMaterial;
    use ValidatesMaterialQuantity;

    public function authorize(): bool
    {
        return $this->user()->can('update', Product::class);
    }

    public function rules(): array
    {
        $material = Material::find($this->integer('material_id'));

        return [
            'material_id' => [
                'required',
                'integer',
                'exists:materials,id',
                Rule::unique('productables', 'productable_id')
                    ->where('product_id', $this->route('product')->id)
                    ->where('productable_type', Material::class)
                    ->where('purpose', ProductMaterialPurposes::installation->value),
            ],
            'quantity' => $this->perProductQuantityRule($material),
            'material_unit_id' => $this->materialUnitRule($material),
            ...$this->unlessPartRules('nullable'),
        ];
    }
}

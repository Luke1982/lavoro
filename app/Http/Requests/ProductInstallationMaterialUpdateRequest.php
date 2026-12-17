<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesInstallationMaterial;
use App\Http\Requests\Concerns\ValidatesMaterialQuantity;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

class ProductInstallationMaterialUpdateRequest extends FormRequest
{
    use ValidatesInstallationMaterial;
    use ValidatesMaterialQuantity;

    public function authorize(): bool
    {
        return $this->user()->can('update', Product::class);
    }

    public function rules(): array
    {
        $material = $this->route('installationMaterial')->material;

        return [
            'quantity' => ['sometimes', ...$this->perProductQuantityRule($material)],
            'material_unit_id' => ['sometimes', ...$this->materialUnitRule($material)],
            ...$this->unlessPartRules('sometimes'),
        ];
    }
}

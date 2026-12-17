<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMaterialUnit;
use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Another unit for a material: not its own usage unit, and not one it already has. */
class MaterialUnitStoreRequest extends FormRequest
{
    use ValidatesMaterialUnit;

    public function authorize(): bool
    {
        return $this->user()->can('update', Material::class);
    }

    public function rules(): array
    {
        /** @var Material $material */
        $material = $this->route('material');

        return [
            'material_usage_unit_id' => [
                'required',
                'integer',
                'exists:material_usage_units,id',
                Rule::notIn(array_filter([$material->material_usage_unit_id])),
                Rule::unique('material_units')->where('material_id', $material->id),
            ],
            ...$this->unitFactorAndPriceRules(),
        ];
    }
}

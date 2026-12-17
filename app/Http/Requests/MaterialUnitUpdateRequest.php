<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMaterialUnit;
use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;

/** What one of a material's other units holds, or what it sells for. */
class MaterialUnitUpdateRequest extends FormRequest
{
    use ValidatesMaterialUnit;

    public function authorize(): bool
    {
        return $this->user()->can('update', Material::class);
    }

    public function rules(): array
    {
        return $this->unitFactorAndPriceRules(partial: true);
    }
}

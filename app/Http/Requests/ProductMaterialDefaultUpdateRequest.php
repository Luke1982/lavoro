<?php

namespace App\Http\Requests;

use App\Enums\DefaultMaterialPrompts;
use App\Http\Requests\Concerns\FollowsQuoteMaterialSource;
use App\Http\Requests\Concerns\ValidatesMaterialQuantity;
use App\Models\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductMaterialDefaultUpdateRequest extends FormRequest
{
    use FollowsQuoteMaterialSource;
    use ValidatesMaterialQuantity;

    public function authorize(): bool
    {
        return $this->user()->can('manageDefaults', Quote::class);
    }

    public function rules(): array
    {
        $material = $this->route('materialDefault')->material;

        return [
            'quantity' => ['sometimes', 'required', 'numeric', 'gt:0', 'max:99999'],
            'prompt' => ['sometimes', 'required', Rule::enum(DefaultMaterialPrompts::class)],
            'material_unit_id' => ['sometimes', ...$this->materialUnitRule($material)],
        ];
    }

    public function messages(): array
    {
        return $this->materialQuantityMessages();
    }
}

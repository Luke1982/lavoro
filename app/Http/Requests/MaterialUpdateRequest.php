<?php

namespace App\Http\Requests;

use App\Models\Material;
use App\Rules\DbRange;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaterialUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('material.update') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'material_category_id' => 'nullable|exists:material_categories,id',
            'material_usage_unit_id' => [
                'nullable',
                'exists:material_usage_units,id',
                Rule::notIn($this->route('material')->units()->pluck('material_usage_unit_id')->all()),
            ],
            'price' => ['nullable', 'numeric', 'min:0', DbRange::decimal(10, 2)],
            'code' => 'nullable|string|max:255',
            'vendor_code' => 'nullable|string|max:255',
            'divisable' => 'boolean',
            'is_active' => 'boolean',
            'is_service' => 'boolean',
            'stock' => ['required', 'numeric', DbRange::decimal(10, 2)],
            'min_stock' => ['required', 'numeric', 'min:0', DbRange::decimal(10, 2)],
            'max_stock' => ['required', 'numeric', 'min:0', DbRange::decimal(10, 2)],
            'ledger_account_id' => ['sometimes', 'nullable', 'integer', 'exists:ledger_accounts,id'],
        ], $this->financialRules());
    }

    /**
     * Only from whoever may see them: anyone else's form loaded them empty, and
     * saving it back would wipe the real values.
     *
     * @return array<string, array<int, mixed>>
     */
    private function financialRules(): array
    {
        if (!$this->user()->can('seeFinancials', Material::class)) {
            return [];
        }

        return [
            'cost_price' => ['nullable', 'numeric', 'min:0', DbRange::decimal(10, 2)],
        ];
    }

    public function messages(): array
    {
        return [
            'material_usage_unit_id.not_in' => 'Dit materiaal heeft deze eenheid al als extra eenheid. Haal hem daar eerst weg.',
        ];
    }
}

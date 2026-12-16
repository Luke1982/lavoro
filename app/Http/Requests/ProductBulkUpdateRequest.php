<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\EditsFieldsInBulk;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Rules\DbRange;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changes a selection of products together: brand, type, keuringstermijn, whether
 * they are active, and attribute values.
 */
class ProductBulkUpdateRequest extends FormRequest
{
    use EditsFieldsInBulk;

    public function authorize(): bool
    {
        return $this->user()->can('update', Product::class);
    }

    public function rules(): array
    {
        return [
            ...$this->bulkRules(),
            'attributes.*.product_attribute_id' => ['required', 'integer', 'exists:product_attributes,id'],
            'attributes.*.product_attribute_value_id' => [
                'required',
                'integer',
                'exists:product_attribute_values,id',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $index = explode('.', $attribute)[1];
                    $attrId = $this->input("attributes.{$index}.product_attribute_id");
                    if (
                        !ProductAttributeValue::where('id', $value)
                            ->where('product_attribute_id', $attrId)
                            ->exists()
                    ) {
                        $fail('De geselecteerde waarde hoort niet bij het opgegeven kenmerk.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->bulkMessages('producten'),
            'brand_id.required' => 'Kies een merk.',
            'product_type_id.required' => 'Kies een producttype.',
        ];
    }

    protected function bulkModel(): string
    {
        return Product::class;
    }

    protected function bulkFieldRules(): array
    {
        return [
            'brand_id' => ['sometimes', 'required', 'integer', 'exists:brands,id'],
            'product_type_id' => ['sometimes', 'required', 'integer', 'exists:product_types,id'],
            'typical_certificate_days' => ['sometimes', 'nullable', 'integer', 'min:1', DbRange::int()],
            'active' => ['sometimes', 'required', 'boolean'],
            'attributes' => ['sometimes', 'array'],
        ];
    }
}

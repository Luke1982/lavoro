<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\EditsFieldsInBulk;
use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;

/** Changes a selection of materials together: categorie, eenheid, actief and deelbaar. */
class MaterialBulkUpdateRequest extends FormRequest
{
    use EditsFieldsInBulk;

    public function authorize(): bool
    {
        return $this->user()->can('update', Material::class);
    }

    public function rules(): array
    {
        return $this->bulkRules();
    }

    public function messages(): array
    {
        return $this->bulkMessages('materialen');
    }

    protected function bulkModel(): string
    {
        return Material::class;
    }

    protected function bulkFieldRules(): array
    {
        return [
            'material_category_id' => ['sometimes', 'nullable', 'integer', 'exists:material_categories,id'],
            'material_usage_unit_id' => ['sometimes', 'nullable', 'integer', 'exists:material_usage_units,id'],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'divisable' => ['sometimes', 'required', 'boolean'],
        ];
    }
}

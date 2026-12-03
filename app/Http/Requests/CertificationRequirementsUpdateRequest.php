<?php

namespace App\Http\Requests;

use App\Models\Certification;
use Illuminate\Foundation\Http\FormRequest;

class CertificationRequirementsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Certification::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'product_type_ids' => ['present', 'array'],
            'product_type_ids.*' => ['integer', 'distinct', 'exists:product_types,id'],
            'product_ids' => ['present', 'array'],
            'product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ];
    }
}

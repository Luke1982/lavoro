<?php

namespace App\Http\Requests;

use App\Models\Certification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserCertificationStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assignTo', [Certification::class, $this->route('user')]) ?? false;
    }

    public function rules(): array
    {
        return [
            'certification_id' => [
                'required',
                'integer',
                'exists:certifications,id',
                Rule::unique('userables', 'userable_id')->where(fn ($query) => $query
                    ->where('user_id', $this->route('user')->id)
                    ->where('userable_type', Certification::class)
                    ->where('type', Certification::PIVOT_TYPE)),
            ],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'certification_id.required' => 'Kies een certificering.',
            'certification_id.unique' => 'Deze certificering heeft de gebruiker al.',
        ];
    }
}

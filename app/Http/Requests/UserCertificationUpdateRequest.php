<?php

namespace App\Http\Requests;

use App\Models\Certification;
use Illuminate\Foundation\Http\FormRequest;

class UserCertificationUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assignTo', [Certification::class, $this->route('user')]) ?? false;
    }

    public function rules(): array
    {
        return [
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Models\Certification;
use Illuminate\Foundation\Http\FormRequest;

class CertificationReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Certification::class) ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}

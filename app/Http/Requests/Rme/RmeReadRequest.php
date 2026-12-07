<?php

namespace App\Http\Requests\Rme;

use App\Models\Rme\RmeSetting;
use Illuminate\Foundation\Http\FormRequest;

class RmeReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', RmeSetting::class);
    }

    public function rules(): array
    {
        return [];
    }
}

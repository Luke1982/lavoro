<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ToolDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('delete', $this->route('tool'));
    }

    public function rules(): array
    {
        return [];
    }
}

<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesTools;
use App\Models\Tool;
use Illuminate\Foundation\Http\FormRequest;

class ToolStoreRequest extends FormRequest
{
    use ValidatesTools;

    public function authorize(): bool
    {
        return $this->user()->can('create', Tool::class);
    }

    /** Left empty, the code is made up when the tool is saved. */
    public function rules(): array
    {
        $rules = $this->toolRules(null);
        $rules['code'] = ['nullable', ...$rules['code']];

        return $rules;
    }

    public function messages(): array
    {
        return $this->toolMessages();
    }

    protected function prepareForValidation(): void
    {
        $this->trimCode();
    }
}

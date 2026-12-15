<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesTools;
use Illuminate\Foundation\Http\FormRequest;

class ToolUpdateRequest extends FormRequest
{
    use ValidatesTools;

    /** Moving a tool into a vehicle is changing the tool, from whichever page. */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('tool'));
    }

    /** Once it has one, the code stays: it is on the label. */
    public function rules(): array
    {
        $rules = $this->toolRules($this->route('tool'));
        $rules['code'] = ['required', ...$rules['code']];

        return array_map(fn (array $rules) => ['sometimes', ...$rules], $rules);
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

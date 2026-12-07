<?php

namespace App\Http\Requests\Rme;

/**
 * A keurmeester as RME knows them: the name in the NMi recognition (WEBREB) and
 * the keurmeester-ID (RME-API). Each saved on its own; empty means none.
 *
 * @property string|null $name
 * @property string|null $code
 */
class RmeTechnicianStoreRequest extends RmeManageRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'code'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9 ()\-,.\'_*À-ÿ]*$/u'],
            'code' => ['sometimes', 'nullable', 'string', 'max:7', 'regex:/^[A-Za-z0-9\-]*$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'RME neemt alleen letters, cijfers, spaties en ( ) - , . \' _ * aan.',
            'code.regex' => 'Een keurmeester-ID is letters, cijfers en streepjes, zoals KM-012.',
        ];
    }
}

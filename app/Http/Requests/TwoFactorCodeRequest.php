<?php

namespace App\Http\Requests;

class TwoFactorCodeRequest extends TwoFactorPendingRequest
{
    public function rules(): array
    {
        return [
            'code' => 'required|string|max:20',
            'trust' => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vul de code in.',
        ];
    }
}

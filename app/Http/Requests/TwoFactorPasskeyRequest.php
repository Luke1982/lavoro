<?php

namespace App\Http\Requests;

class TwoFactorPasskeyRequest extends TwoFactorPendingRequest
{
    public function rules(): array
    {
        return [
            'credential' => 'required|string|max:32768',
            'trust' => 'sometimes|boolean',
        ];
    }
}

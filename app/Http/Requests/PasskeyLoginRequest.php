<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Anyone may try: nobody is logged in yet, and the passkey's signature is the permission. */
class PasskeyLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'credential' => 'required|string|max:32768',
        ];
    }
}

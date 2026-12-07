<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/** One of the person's own methods, or none to go back to the list. */
class TwoFactorChooseRequest extends TwoFactorPendingRequest
{
    public function rules(): array
    {
        return [
            'method' => ['nullable', Rule::in($this->loggingIn()->twoFactorMethods()->map->value->all())],
        ];
    }
}

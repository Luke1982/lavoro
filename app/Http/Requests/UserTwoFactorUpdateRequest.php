<?php

namespace App\Http\Requests;

use App\Enums\TwoFactorMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserTwoFactorUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('chooseSecondFactor', $this->route('user'));
    }

    public function rules(): array
    {
        return [
            'methods' => ['present', 'array'],
            'methods.*' => ['distinct', Rule::enum(TwoFactorMethod::class)],
        ];
    }
}

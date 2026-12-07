<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UserTwoFactorManageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageSecondFactor', $this->route('user'));
    }

    public function rules(): array
    {
        return [];
    }
}

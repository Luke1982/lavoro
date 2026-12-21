<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesStandardEmails;
use App\Models\StandardEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class StandardEmailStoreRequest extends FormRequest
{
    use ValidatesStandardEmails;

    public function authorize(): bool
    {
        return Auth::user()->can('manage', StandardEmail::class);
    }

    public function rules(): array
    {
        return $this->standardEmailRules();
    }

    public function messages(): array
    {
        return $this->standardEmailMessages();
    }

    public function attributes(): array
    {
        return $this->standardEmailAttributes();
    }
}

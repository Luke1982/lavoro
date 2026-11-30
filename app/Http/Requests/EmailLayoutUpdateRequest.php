<?php

namespace App\Http\Requests;

use App\Domain\Mail\Layout\EmailLayout;
use Illuminate\Foundation\Http\FormRequest;

class EmailLayoutUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage', EmailLayout::class);
    }

    public function rules(): array
    {
        return EmailLayout::rules('layout');
    }

    public function attributes(): array
    {
        return EmailLayout::attributes('layout');
    }

    public function messages(): array
    {
        return EmailLayout::messages('layout');
    }
}

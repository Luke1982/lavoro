<?php

namespace App\Http\Requests;

use App\Domain\Mail\Layout\EmailLayout;
use Illuminate\Foundation\Http\FormRequest;

class EmailLayoutReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage', EmailLayout::class);
    }

    public function rules(): array
    {
        return [];
    }
}

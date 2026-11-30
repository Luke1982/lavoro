<?php

namespace App\Http\Requests;

use App\Domain\Letterhead\Letterhead;
use Illuminate\Foundation\Http\FormRequest;

class LetterheadReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage', Letterhead::class);
    }

    public function rules(): array
    {
        return [];
    }
}

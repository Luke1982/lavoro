<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A picture that goes out to every customer on the letterhead is no secret to a colleague. */
class LetterheadImageReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [];
    }
}

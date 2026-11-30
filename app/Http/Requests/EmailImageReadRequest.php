<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** A picture that goes out in every mail to every customer is no secret to a colleague. */
class EmailImageReadRequest extends FormRequest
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

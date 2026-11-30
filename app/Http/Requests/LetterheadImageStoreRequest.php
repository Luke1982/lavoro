<?php

namespace App\Http\Requests;

use App\Domain\Letterhead\Letterhead;
use App\Rules\WithinStorageQuota;
use Illuminate\Foundation\Http\FormRequest;

class LetterheadImageStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage', Letterhead::class);
    }

    /** No SVG: most mail programs do not show it, and dompdf only partly. */
    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:png,jpg,jpeg,gif', 'max:2048', new WithinStorageQuota],
        ];
    }
}

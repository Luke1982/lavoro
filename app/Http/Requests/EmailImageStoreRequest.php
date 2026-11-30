<?php

namespace App\Http\Requests;

use App\Domain\Mail\Layout\EmailLayout;
use App\Rules\WithinStorageQuota;
use Illuminate\Foundation\Http\FormRequest;

class EmailImageStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage', EmailLayout::class);
    }

    /** No SVG: most mail programs do not show it. */
    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:png,jpg,jpeg,gif', 'max:2048', new WithinStorageQuota],
        ];
    }
}

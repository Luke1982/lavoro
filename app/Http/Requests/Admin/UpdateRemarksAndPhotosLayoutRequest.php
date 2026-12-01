<?php

namespace App\Http\Requests\Admin;

use App\Enums\RemarksAndPhotosLayout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How a werkbon shows its remarks and photos: only an admin chooses it. */
class UpdateRemarksAndPhotosLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'value' => ['required', Rule::enum(RemarksAndPhotosLayout::class)],
        ];
    }

    public function layout(): RemarksAndPhotosLayout
    {
        return RemarksAndPhotosLayout::from($this->validated('value'));
    }
}

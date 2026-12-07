<?php

namespace App\Http\Requests\Rme;

use App\Models\Rme\RmeSetting;
use Illuminate\Foundation\Http\FormRequest;

/** Anything that changes what goes to RME, or sends it. */
class RmeManageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', RmeSetting::class);
    }

    public function rules(): array
    {
        return [];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\QuoteMaterialSources;
use App\Models\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductQuoteMaterialsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageDefaults', Quote::class);
    }

    public function rules(): array
    {
        return [
            'quote_materials' => ['required', Rule::enum(QuoteMaterialSources::class)],
        ];
    }
}

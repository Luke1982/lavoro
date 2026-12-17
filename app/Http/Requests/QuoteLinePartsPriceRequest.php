<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Putting the required parts under a product on a quote into its price, or pricing them apart. */
class QuoteLinePartsPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('quote'));
    }

    public function rules(): array
    {
        return [
            'in_price' => ['required', 'boolean'],
        ];
    }
}

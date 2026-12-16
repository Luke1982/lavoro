<?php

namespace App\Http\Requests;

use App\Domain\Scanning\Scanner;
use Illuminate\Foundation\Http\FormRequest;

class OfflineProductsRequest extends FormRequest
{
    /** Whoever may scan keeps the products and deliveries they may find on the phone. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('use', Scanner::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['since' => 'nullable|date'];
    }
}

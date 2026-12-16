<?php

namespace App\Http\Requests;

use App\Domain\Scanning\Scanner;
use Illuminate\Foundation\Http\FormRequest;

class ScanLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('use', Scanner::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['code' => 'required|string|max:255'];
    }
}

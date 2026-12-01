<?php

namespace App\Http\Requests;

use App\Models\Assistant;
use Illuminate\Foundation\Http\FormRequest;

class AssistantSpreadsheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('download', [Assistant::class, $this->route('spreadsheet')]) ?? false;
    }

    public function rules(): array
    {
        return [
            'tz' => ['nullable', 'string', 'timezone'],
            'columns' => ['nullable', 'array', 'max:10'],
            'columns.*' => ['array', 'max:30'],
            'columns.*.*' => ['string', 'max:100'],
            'details' => ['nullable', 'array', 'max:10'],
            'details.*' => ['array', 'max:30'],
            'details.*.*' => ['string', 'max:100'],
        ];
    }
}

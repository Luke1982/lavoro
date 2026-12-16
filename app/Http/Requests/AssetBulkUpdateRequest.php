<?php

namespace App\Http\Requests;

use App\Enums\AssetStatusses;
use App\Http\Requests\Concerns\EditsFieldsInBulk;
use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Changes a selection of machines together: status and the date of the next keuring. */
class AssetBulkUpdateRequest extends FormRequest
{
    use EditsFieldsInBulk;

    public function authorize(): bool
    {
        return $this->user()->can('update', Asset::class) && $this->seesTheSelection();
    }

    public function rules(): array
    {
        return $this->bulkRules();
    }

    public function messages(): array
    {
        return [
            ...$this->bulkMessages('machines'),
            'status.required' => 'Kies een status.',
            'next_service_date.date' => 'Volgende keuring moet een geldige datum zijn.',
        ];
    }

    protected function bulkModel(): string
    {
        return Asset::class;
    }

    protected function bulkFieldRules(): array
    {
        return [
            'status' => ['sometimes', 'required', Rule::enum(AssetStatusses::class)],
            'next_service_date' => ['sometimes', 'nullable', 'date'],
        ];
    }
}

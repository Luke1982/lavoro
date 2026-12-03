<?php

namespace App\Http\Requests;

use App\Enums\ServiceCheckTypes;
use App\Http\Requests\Concerns\ValidatesNominal;
use App\Models\ServiceCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Only the nominal value and unit of a numeric keurpunt, as the canvas of maximum faults sets them. */
class ServiceCheckNominalUpdateRequest extends FormRequest
{
    use ValidatesNominal;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', ServiceCheck::class);
    }

    public function rules(): array
    {
        return $this->nominalRules(Rule::prohibitedIf(
            fn () => $this->route('servicecheck')->type !== ServiceCheckTypes::number->name,
        ));
    }

    public function messages(): array
    {
        return $this->nominalMessages();
    }
}

<?php

namespace App\Http\Requests;

use App\Domain\Faults\FaultNumber;
use App\Enums\ServiceCheckTypes;
use App\Models\ServiceCheck;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @property array<int> $product_type_ids
 */
class ServiceCheckStoreUpdateRequest extends FormRequest
{
    /** Making one asks for create, changing the one in the route for update. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can($this->route('servicecheck') ? 'update' : 'create', ServiceCheck::class);
    }

    /** A nominal value typed the Dutch way, 1,5 or 1.040,5, is the number it reads as; anything else stays as typed and is refused. */
    protected function prepareForValidation(): void
    {
        $nominal = $this->input('nominal');
        $number = is_scalar($nominal) ? FaultNumber::parse($nominal) : null;

        if ($number !== null) {
            $this->merge(['nominal' => $number]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'product_type_ids' => ['required', 'array', 'min:1'],
            'product_type_ids.*' => ['integer', 'exists:product_types,id'],
            'service_check_group_id' => 'nullable|exists:service_check_groups,id',
            'type' => ['required', Rule::in(array_column(ServiceCheckTypes::cases(), 'name'))],
            'order' => 'nullable|integer|min:0',
            'nominal' => ['nullable', 'numeric', 'between:-999999999,999999999', 'prohibited_unless:type,' . ServiceCheckTypes::number->name],
            'measurement_unit_id' => ['nullable', 'integer', 'exists:measurement_units,id', 'prohibited_unless:type,' . ServiceCheckTypes::number->name],
        ];
    }

    public function messages(): array
    {
        return [
            'nominal.numeric' => 'De nominale waarde is een getal.',
            'nominal.prohibited_unless' => 'Alleen een keurpunt van het type ‘Een getal’ heeft een nominale waarde.',
            'measurement_unit_id.prohibited_unless' => 'Alleen een keurpunt van het type ‘Een getal’ heeft een eenheid.',
            'measurement_unit_id.exists' => 'Die eenheid bestaat niet meer. Kies een andere.',
        ];
    }
}

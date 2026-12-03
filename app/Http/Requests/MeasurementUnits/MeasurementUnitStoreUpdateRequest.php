<?php

namespace App\Http\Requests\MeasurementUnits;

use App\Models\MeasurementUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A unit's symbol and what it measures. Making one asks for creating
 * keurpunten, changing one for changing them: it changes every keurpunt in it.
 */
class MeasurementUnitStoreUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can($this->route('measurementunit') ? 'update' : 'create', MeasurementUnit::class);
    }

    public function rules(): array
    {
        return [
            'symbol' => ['required', 'string', 'max:20', Rule::unique('measurement_units', 'symbol')->ignore($this->route('measurementunit'))],
            'name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'symbol.required' => 'Vul de eenheid in, zoals bar of °C.',
            'symbol.max' => 'Een eenheid is hooguit 20 tekens.',
            'symbol.unique' => 'Die eenheid bestaat al.',
            'name.max' => 'De omschrijving is hooguit 100 tekens.',
        ];
    }
}

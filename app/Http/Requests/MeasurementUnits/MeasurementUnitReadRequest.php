<?php

namespace App\Http\Requests\MeasurementUnits;

use App\Models\MeasurementUnit;
use Illuminate\Foundation\Http\FormRequest;

/** The units belong to the keurpunten: who may see those sees them. */
class MeasurementUnitReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', MeasurementUnit::class);
    }

    public function rules(): array
    {
        return [];
    }
}

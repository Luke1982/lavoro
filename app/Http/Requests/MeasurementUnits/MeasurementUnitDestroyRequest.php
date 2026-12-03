<?php

namespace App\Http\Requests\MeasurementUnits;

use App\Models\MeasurementUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** A unit keurpunten still read in stays: they would lose what their nominal value means. */
class MeasurementUnitDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('delete', MeasurementUnit::class);
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var MeasurementUnit $unit */
            $unit = $this->route('measurementunit');
            $count = $unit->serviceChecks()->count();

            if ($count > 0) {
                $validator->errors()->add('unit', $unit->symbol . ' hoort bij ' . ($count === 1 ? '1 keurpunt' : $count . ' keurpunten') . '. Geef die eerst een andere eenheid.');
            }
        }];
    }
}

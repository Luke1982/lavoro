<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVehicles;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

/** Looking a plate up while making a vehicle: whoever may make one may ask. */
class VehicleRegisterLookupRequest extends FormRequest
{
    use ValidatesVehicles;

    public function authorize(): bool
    {
        return $this->user()->can('create', Vehicle::class);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeLicensePlate();
    }

    public function rules(): array
    {
        return [
            'license_plate' => ['required', 'string', 'max:20'],
        ];
    }
}

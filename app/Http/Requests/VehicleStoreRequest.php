<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVehicles;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class VehicleStoreRequest extends FormRequest
{
    use ValidatesVehicles;

    public function authorize(): bool
    {
        return $this->user()->can('create', Vehicle::class);
    }

    public function rules(): array
    {
        return $this->vehicleRules(null);
    }

    public function messages(): array
    {
        return $this->vehicleMessages();
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeLicensePlate();
    }
}

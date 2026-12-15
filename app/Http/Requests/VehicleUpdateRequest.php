<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesVehicles;
use Illuminate\Foundation\Http\FormRequest;

class VehicleUpdateRequest extends FormRequest
{
    use ValidatesVehicles;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('vehicle'));
    }

    public function rules(): array
    {
        return array_map(
            fn (array $rules) => ['sometimes', ...$rules],
            $this->vehicleRules($this->route('vehicle'))
        );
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

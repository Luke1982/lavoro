<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleToolMoveRequest extends FormRequest
{
    /**
     * Whoever drives this vehicle, also without the right to change tools: a
     * tool in or out of your own vehicle is where it lies, not what it is.
     */
    public function authorize(): bool
    {
        return $this->user()->can('load', $this->route('vehicle'))
            && $this->user()->can('view', $this->route('tool'));
    }

    /** In: into this vehicle, also from another one. Out: from this vehicle to the warehouse. */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(['in', 'out'])],
        ];
    }

    public function messages(): array
    {
        return [
            'direction.required' => 'Kies of het in het voertuig gaat of eruit.',
        ];
    }
}

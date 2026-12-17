<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesMaterialQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleMaterialMoveRequest extends FormRequest
{
    use ValidatesMaterialQuantity;

    /** Whoever drives this vehicle and may read materials. */
    public function authorize(): bool
    {
        return $this->user()->can('load', $this->route('vehicle'))
            && $this->user()->can('view', $this->route('material'));
    }

    /** In: from the warehouse into the vehicle. Out: back to the warehouse. */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::in(['in', 'out'])],
            'quantity' => $this->materialQuantityRule($this->route('material')),
            'material_unit_id' => $this->materialUnitRule($this->route('material'), in_stock: true),
        ];
    }

    public function messages(): array
    {
        return [
            'direction.required' => 'Kies of het in het voertuig gaat of eruit.',
            ...$this->materialQuantityMessages(),
            'material_unit_id.exists' => 'Kies een andere eenheid. Bij deze is niet ingevuld hoeveel erin gaat, dus Lavoro weet niet hoeveel de voorraad verandert.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Asking the RDW again changes the vehicle: whoever may change it may ask. */
class VehicleRegisterFetchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('vehicle'));
    }

    public function rules(): array
    {
        return [];
    }
}

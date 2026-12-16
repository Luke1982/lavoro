<?php

namespace App\Http\Requests;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;

class VehicleLoadLookupRequest extends FormRequest
{
    /** Whoever drives a vehicle may look up what a scanned code is, to load it or take it out. */
    public function authorize(): bool
    {
        return $this->user()->can('load', Vehicle::class);
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:255'],
        ];
    }
}

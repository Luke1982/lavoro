<?php

namespace App\Http\Requests\Admin;

use App\Domain\Planning\AppointmentPhotos;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Whether technicians take photos when they sign off on their times on an
 * appointment, and how many each of them takes. Switched off, the number goes
 * along as whatever it was and is stored as zero (AppointmentPhotos::save).
 */
class UpdateAppointmentPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'minimum' => ['exclude_unless:enabled,true', 'required', 'integer', 'min:0', 'max:' . AppointmentPhotos::MAX_MINIMUM],
        ];
    }

    public function messages(): array
    {
        $range = 'Kies een aantal tussen 0 en ' . AppointmentPhotos::MAX_MINIMUM . '.';

        return [
            'minimum.required' => "Vul in hoeveel foto's, of 0 voor geen minimum.",
            'minimum.integer' => "Vul een heel aantal foto's in.",
            'minimum.min' => $range,
            'minimum.max' => $range,
        ];
    }
}

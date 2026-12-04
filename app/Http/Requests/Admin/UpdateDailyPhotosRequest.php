<?php

namespace App\Http\Requests\Admin;

use App\Domain\ServiceOrders\DailyPhotos;
use App\Enums\DailyPhotosEnforcement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * How many photos a werkbon needs on each day it is planned, and who the
 * missing ones hold back from signing off (DailyPhotos). Zero is no minimum.
 */
class UpdateDailyPhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'minimum' => ['required', 'integer', 'min:0', 'max:' . DailyPhotos::MAX_MINIMUM],
            'enforcement' => ['required', Rule::enum(DailyPhotosEnforcement::class)],
        ];
    }

    public function messages(): array
    {
        $range = 'Kies een aantal tussen 0 en ' . DailyPhotos::MAX_MINIMUM . '.';

        return [
            'minimum.required' => "Vul in hoeveel foto's, of 0 voor geen minimum.",
            'minimum.integer' => "Vul een heel aantal foto's in.",
            'minimum.min' => $range,
            'minimum.max' => $range,
            'enforcement.required' => 'Kies wie er niet kan afronden.',
            'enforcement.enum' => 'Kies wie er niet kan afronden.',
        ];
    }
}

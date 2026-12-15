<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Vehicles\LicensePlate;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a vehicle may hold, the same on creating and on editing it. A licence
 * plate is written one way (LicensePlate), so "vx 123 b" and "VX-123-B" are the
 * same plate. Drivers are the customer's own people: never one of MajorLabel's
 * accounts, which the customer does not see anywhere.
 *
 * @mixin FormRequest
 */
trait ValidatesVehicles
{
    /** @return array<string, array<int, mixed>> */
    protected function vehicleRules(?Vehicle $vehicle): array
    {
        return [
            'license_plate' => ['nullable', 'string', 'max:20', Rule::unique('vehicles', 'license_plate')->ignore($vehicle)],
            'brand' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'apk_expires_on' => ['nullable', 'date'],
            'driver_ids' => ['array'],
            'driver_ids.*' => ['integer', 'distinct', Rule::in(User::query()->withoutSuperAdmins()->pluck('users.id')->all())],
        ];
    }

    /** @return array<string, string> */
    protected function vehicleMessages(): array
    {
        return [
            'license_plate.unique' => 'Er is al een voertuig met dit kenteken.',
            'driver_ids.*.in' => 'Deze bestuurder bestaat niet.',
        ];
    }

    protected function normalizeLicensePlate(): void
    {
        if (is_string($this->input('license_plate'))) {
            $this->merge(['license_plate' => LicensePlate::normalize($this->input('license_plate'))]);
        }
    }
}

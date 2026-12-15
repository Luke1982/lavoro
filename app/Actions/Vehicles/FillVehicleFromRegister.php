<?php

namespace App\Actions\Vehicles;

use App\Domain\Integrations\Contracts\LooksUpVehicles;
use App\Domain\Vehicles\VehicleCatalog;
use App\Models\Vehicle;

/**
 * Brand, model and APK date of a vehicle, as the register knows its licence
 * plate. Saved like any other change, so the timeline shows what was filled
 * in and what it replaced.
 *
 * A vehicle just made keeps what was typed and only gets what was left empty;
 * a vehicle whose plate changed is a different vehicle on paper, and takes
 * everything the register says.
 */
final class FillVehicleFromRegister
{
    private const FIELDS = ['brand', 'model', 'apk_expires_on'];

    public function __construct(private LooksUpVehicles $register) {}

    /** False when the register does not know the plate. A vehicle with nothing left to fill is not asked about. */
    public function handle(Vehicle $vehicle, bool $replace): bool
    {
        if ($vehicle->license_plate === null) {
            return false;
        }

        $open = $replace ? self::FIELDS : array_filter(self::FIELDS, fn (string $field) => blank($vehicle->getAttribute($field)));

        if ($open === []) {
            return true;
        }

        $values = $this->valuesFor($vehicle->license_plate);

        if ($values === null) {
            return false;
        }

        $vehicle->update(array_intersect_key($values, array_flip($open)));

        return true;
    }

    /**
     * What the register knows of a plate, in the names the catalog uses: the
     * drawer fills it in while someone types, before there is a vehicle.
     *
     * @return array<string, string>|null null when the register does not know the plate
     */
    public function valuesFor(string $license_plate): ?array
    {
        $found = $this->register->vehicle($license_plate);

        if ($found === null) {
            return null;
        }

        return array_filter([
            ...VehicleCatalog::recognise($found->brand, $found->model),
            'apk_expires_on' => $found->apk_expires_on,
        ], fn (?string $value) => $value !== null);
    }
}

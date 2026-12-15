<?php

namespace App\Domain\Integrations\Registers;

use App\Domain\Integrations\Contracts\LooksUpVehicles;
use App\Domain\Integrations\Data\VehicleData;

/**
 * Knows no vehicle at all: where looking plates up is switched off
 * (services.rdw.lookups), such as in the tests, which must not ask the RDW
 * about every vehicle a factory makes.
 */
final class NoVehicleRegister implements LooksUpVehicles
{
    public function vehicle(string $license_plate): ?VehicleData
    {
        return null;
    }
}

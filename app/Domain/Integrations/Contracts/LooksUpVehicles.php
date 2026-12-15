<?php

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Data\VehicleData;

/**
 * A register that knows a vehicle by its licence plate. Not a connector:
 * there is no connection to make and nothing to log in with, so every
 * customer has it without setting anything up.
 */
interface LooksUpVehicles
{
    /**
     * The vehicle with this plate, or null when the register does not know it.
     * Throws IntegrationUnavailable when the register cannot be reached, and a
     * Refusal with what it said when it turns the question down.
     */
    public function vehicle(string $license_plate): ?VehicleData;
}

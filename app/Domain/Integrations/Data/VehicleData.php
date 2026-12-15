<?php

namespace App\Domain\Integrations\Data;

/**
 * A vehicle as a public register describes it: the make and the trade name
 * as the register writes them (in capitals at the RDW), and the day its MOT
 * (APK) runs out. Matching them to Lavoro's own list is VehicleCatalog's job.
 */
final class VehicleData
{
    public function __construct(
        public readonly string $license_plate,
        public readonly ?string $brand,
        public readonly ?string $model,
        public readonly ?string $apk_expires_on,
    ) {}
}

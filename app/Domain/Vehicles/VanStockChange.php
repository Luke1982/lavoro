<?php

namespace App\Domain\Vehicles;

use App\Models\Vehicle;

/** How many of a material went into or out of a vehicle, and its count there before and after. */
final readonly class VanStockChange
{
    public function __construct(
        public Vehicle $vehicle,
        public float $quantity,
        public float $before,
        public float $after,
    ) {}
}

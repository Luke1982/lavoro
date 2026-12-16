<?php

namespace App\Domain\Vehicles;

/**
 * What one booking moved: a part from a vehicle, the rest in the warehouse.
 * The warehouse count before and after is null when the warehouse was not
 * touched, as when a vehicle held all of it.
 */
final readonly class StockMovement
{
    public function __construct(
        public ?VanStockChange $van = null,
        public ?float $stock_before = null,
        public ?float $stock_after = null,
    ) {}

    public function fromVehicle(): float
    {
        return $this->van?->quantity ?? 0.0;
    }
}

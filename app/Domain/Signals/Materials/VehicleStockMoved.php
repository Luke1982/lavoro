<?php

namespace App\Domain\Signals\Materials;

use App\Domain\Signals\BaseSignal;
use App\Domain\Vehicles\VanStockChange;
use App\Models\Material;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;

/**
 * A material went between the warehouse and a vehicle. On the material and on
 * the vehicle, with both counts before and after.
 */
abstract class VehicleStockMoved extends BaseSignal
{
    use ReportsStock;

    public function __construct(
        public Material $material,
        public VanStockChange $van,
        public float $stock_before,
        public float $stock_after,
    ) {
        parent::__construct();
    }

    public function subject(): Model
    {
        return $this->material;
    }

    public function activityCategory(): string
    {
        return 'material';
    }

    /** @return array<int, Vehicle> */
    public function activityContext(): array
    {
        return [$this->van->vehicle];
    }

    public function requiredPermission(): ?string
    {
        return 'material.read';
    }

    public function changes(): array
    {
        return self::stockChanges($this->stock_before, $this->stock_after, $this->van);
    }
}

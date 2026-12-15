<?php

namespace App\Jobs;

use App\Actions\Vehicles\FillVehicleFromRegister;
use App\Models\Vehicle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Asks the RDW again about a plate it could not be asked about when it was
 * typed in. Gives up quietly when the plate has changed since: that plate
 * got its own lookup.
 */
class FillVehicleFromRegisterJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public int $vehicle_id, public string $license_plate, public bool $replace) {}

    public function handle(FillVehicleFromRegister $fill): void
    {
        $vehicle = Vehicle::find($this->vehicle_id);

        if ($vehicle === null || $vehicle->license_plate !== $this->license_plate) {
            return;
        }

        $fill->handle($vehicle, $this->replace);
    }
}

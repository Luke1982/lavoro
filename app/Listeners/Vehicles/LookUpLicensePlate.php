<?php

namespace App\Listeners\Vehicles;

use App\Actions\Vehicles\FillVehicleFromRegister;
use App\Domain\Integrations\IntegrationUnavailable;
use App\Domain\Signals\ModelChanged;
use App\Exceptions\Refusal;
use App\Jobs\FillVehicleFromRegisterJob;
use App\Models\Vehicle;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;

/**
 * A vehicle that gets a licence plate, on the screen or through the assistant,
 * gets its brand, model and APK date from the RDW. After the commit, because
 * it asks an outside register; while the request is still running, so the page
 * that follows shows them. When the RDW cannot be reached it is asked again
 * from the queue. Whatever happens there, the vehicle itself is saved.
 */
class LookUpLicensePlate implements ShouldHandleEventsAfterCommit
{
    public function __construct(private FillVehicleFromRegister $fill) {}

    public function handle(ModelChanged $signal): void
    {
        $vehicle = $signal->model;

        if (!$vehicle instanceof Vehicle || !$this->gotAPlate($signal)) {
            return;
        }

        $vehicle = $vehicle->fresh();

        if ($vehicle?->license_plate === null) {
            return;
        }

        $replace = $signal->action === 'updated';

        try {
            $this->fill->handle($vehicle, $replace);
        } catch (IntegrationUnavailable) {
            FillVehicleFromRegisterJob::dispatch($vehicle->id, $vehicle->license_plate, $replace);
        } catch (Refusal $refusal) {
            Log::warning('RDW refused a licence plate lookup', ['vehicle_id' => $vehicle->id, 'message' => $refusal->getMessage()]);
        }
    }

    private function gotAPlate(ModelChanged $signal): bool
    {
        return match ($signal->action) {
            'created' => $signal->model->license_plate !== null,
            'updated' => collect($signal->changes)->contains('field', 'license_plate'),
            default => false,
        };
    }
}

<?php

namespace App\Domain\Integrations\Registers;

use App\Domain\Integrations\Contracts\LooksUpVehicles;
use App\Domain\Integrations\Data\VehicleData;
use App\Domain\Integrations\IntegrationUnavailable;
use App\Domain\Vehicles\LicensePlate;
use App\Exceptions\Refusal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The RDW's register of every vehicle with a Dutch licence plate, from its
 * open data (dataset "Gekentekende voertuigen", m9d7-ebf2): free and without
 * a key. The plate is asked for without dashes, in capitals.
 */
final class RdwVehicleRegister implements LooksUpVehicles
{
    private const URL = 'https://opendata.rdw.nl/resource/m9d7-ebf2.json';

    public function vehicle(string $license_plate): ?VehicleData
    {
        $plate = LicensePlate::bare($license_plate);

        if ($plate === '') {
            return null;
        }

        try {
            $response = Http::acceptJson()->timeout(5)->get(self::URL, [
                'kenteken' => $plate,
                '$select' => 'kenteken,merk,handelsbenaming,vervaldatum_apk',
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('RDW did not answer', ['error' => $exception->getMessage()]);

            throw new IntegrationUnavailable('De RDW is nu niet bereikbaar. Probeer het later nog eens.');
        }

        if ($response->status() === 429 || $response->serverError()) {
            throw new IntegrationUnavailable('De RDW is nu niet bereikbaar (' . $response->status() . '). Probeer het later nog eens.');
        }

        if (!$response->successful()) {
            throw new Refusal('De RDW wees de vraag af: ' . ($response->json('message') ?? 'status ' . $response->status()));
        }

        $row = $response->json('0');

        if (!is_array($row)) {
            return null;
        }

        return new VehicleData(
            license_plate: $plate,
            brand: filled($row['merk'] ?? null) ? trim($row['merk']) : null,
            model: filled($row['handelsbenaming'] ?? null) ? trim($row['handelsbenaming']) : null,
            apk_expires_on: self::date($row['vervaldatum_apk'] ?? null),
        );
    }

    /** The RDW writes days as 20270401. */
    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{8}$/', $value)
            ? Carbon::createFromFormat('Ymd', $value)->format('Y-m-d')
            : null;
    }
}

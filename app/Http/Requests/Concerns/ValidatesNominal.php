<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Faults\FaultNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A numeric keurpunt's nominal value and unit, wherever they are set: under
 * Keurpunten and on the canvas of maximum faults. Only a keurpunt of the type
 * number has them.
 *
 * @mixin FormRequest
 */
trait ValidatesNominal
{
    /** A nominal value typed the Dutch way, 1,5 or 1.040,5, is the number it reads as; anything else stays as typed and is refused. */
    protected function prepareForValidation(): void
    {
        $nominal = $this->input('nominal');
        $number = is_scalar($nominal) ? FaultNumber::parse($nominal) : null;

        if ($number !== null) {
            $this->merge(['nominal' => $number]);
        }
    }

    /**
     * @param  mixed  $numbers_only  the rule that refuses both on a keurpunt that is not a number
     * @return array<string, array<int, mixed>>
     */
    protected function nominalRules(mixed $numbers_only): array
    {
        return [
            'nominal' => ['nullable', 'numeric', 'between:-999999999,999999999', $numbers_only],
            'measurement_unit_id' => ['nullable', 'integer', 'exists:measurement_units,id', $numbers_only],
        ];
    }

    /** @return array<string, string> */
    protected function nominalMessages(): array
    {
        $no_nominal = 'Alleen een keurpunt van het type ‘Een getal’ heeft een nominale waarde.';
        $no_unit = 'Alleen een keurpunt van het type ‘Een getal’ heeft een eenheid.';

        return [
            'nominal.numeric' => 'De nominale waarde is een getal.',
            'nominal.prohibited' => $no_nominal,
            'nominal.prohibited_unless' => $no_nominal,
            'measurement_unit_id.prohibited' => $no_unit,
            'measurement_unit_id.prohibited_unless' => $no_unit,
            'measurement_unit_id.exists' => 'Die eenheid bestaat niet meer. Kies een andere.',
        ];
    }
}

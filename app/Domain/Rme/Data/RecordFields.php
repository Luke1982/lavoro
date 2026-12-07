<?php

namespace App\Domain\Rme\Data;

/**
 * The fields of an RmeRecord as a person reads them, and what to do when one is
 * missing. One list, whichever way RME is reached: a missing bedrijfsnummer is
 * explained the same way to everyone who needs one.
 */
final class RecordFields
{
    public const LABELS = [
        'ki_number' => 'KI-nummer',
        'company_number' => 'Bedrijfsnummer',
        'brand' => 'Merk',
        'type' => 'Type',
        'serial_number' => 'Serienummer',
        'sequence_number' => 'Volgnummer',
        'certificate_number' => 'NMi-certificaatnummer',
        'instrument_kind' => 'Soort meetmiddel',
        'first_inspection_on' => 'Datum eerste keuring',
        'remark' => 'Opmerking',
        'expires_on' => 'Vervaldatum',
        'technician_name' => 'Keurmeester',
        'technician_code' => 'Keurmeester-ID',
    ];

    private const MISSING = [
        'ki_number' => 'De klant van deze machine heeft geen KI-nummer. Vul het in bij de klant; de keuring gaat dan mee met de volgende ronde.',
        'company_number' => 'De klant van deze machine heeft geen bedrijfsnummer van de RDW. Vul het in bij de klant; de keuring gaat dan mee met de volgende ronde.',
        'certificate_number' => 'Het product van deze machine heeft geen NMi-certificaatnummer. Vul het in bij het product.',
        'instrument_kind' => 'Het product van deze machine heeft geen soort meetmiddel.',
        'technician_name' => 'De keuring heeft geen keurmeester.',
        'technician_code' => 'De keurmeester van deze keuring heeft geen keurmeester-ID. Vul het in onder RME, Instellingen, Keurmeesters.',
    ];

    public static function label(string $field): string
    {
        return self::LABELS[$field] ?? $field;
    }

    public static function missing(string $field): string
    {
        return self::MISSING[$field] ?? self::label($field) . ' ontbreekt.';
    }
}

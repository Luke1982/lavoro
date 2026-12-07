<?php

namespace App\Domain\Rme\Data;

use App\Domain\Rme\RmeProcess;

/**
 * One keuring as it is reported to RME, whichever way it goes: everything any way
 * of reaching RME asks, gathered once by RecordBuilder. Each gateway's FieldRules
 * say which of these it needs and how it writes them; nothing here knows a file or
 * an API.
 *
 * The owner is named twice because the two ways name it differently: WEBREB by the
 * garage's KI-nummer, the RME-API by its RDW bedrijfsnummer. The same goes for the
 * keurmeester: WEBREB by name, the API by the keurmeester-ID the RDW gave.
 *
 * Stored with the submission, so what was sent can always be shown as it was sent.
 */
final class RmeRecord
{
    public function __construct(
        public readonly RmeProcess $process,
        public readonly ?string $ki_number,
        public readonly ?string $company_number,
        public readonly ?string $brand,
        public readonly ?string $type,
        public readonly ?string $serial_number,
        public readonly ?int $sequence_number,
        public readonly ?string $certificate_number,
        public readonly ?string $instrument_kind,
        public readonly ?string $first_inspection_on,
        public readonly ?string $remark,
        public readonly string $expires_on,
        public readonly ?string $technician_name,
        public readonly ?string $technician_code,
    ) {}

    /** Merk, type, serienummer and volgnummer: how RME names a meetmiddel, and how an answer is matched back. */
    public function identity(): Identity
    {
        return new Identity((string) $this->brand, (string) $this->type, (string) $this->serial_number, $this->sequence_number);
    }

    /** @return array<string, string|int|null> */
    public function toArray(): array
    {
        return ['process' => $this->process->value] + array_diff_key(get_object_vars($this), ['process' => true]);
    }

    /** @param  array<string, string|int|null>  $values */
    public static function fromArray(array $values): self
    {
        $process = RmeProcess::from($values['process']);
        unset($values['process']);

        return new self($process, ...$values);
    }
}

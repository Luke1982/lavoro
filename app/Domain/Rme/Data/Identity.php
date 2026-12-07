<?php

namespace App\Domain\Rme\Data;

use App\Domain\Rme\RmeText;

/**
 * A meetmiddel as RME tells one from another: merk, type and serienummer, and for
 * one part of a combined meetmiddel its volgnummer. An answer comes back with
 * nothing else, so this is what matches it to what was sent.
 */
final class Identity
{
    public function __construct(
        public readonly string $brand,
        public readonly string $type,
        public readonly string $serial_number,
        public readonly ?int $sequence_number = null,
    ) {}

    /**
     * The serial with its volgnummer behind it as '-n': how WEBREB has always
     * written a part of a combined meetmiddel, and so how its answers name it. The
     * RME-API takes the two apart.
     */
    public function fullSerial(): string
    {
        return $this->serial_number . ($this->sequence_number === null ? '' : '-' . $this->sequence_number);
    }

    public function key(): string
    {
        return RmeText::key($this->brand) . '|' . RmeText::key($this->type) . '|' . $this->serialKey();
    }

    public function serialKey(): string
    {
        return RmeText::key($this->fullSerial());
    }
}

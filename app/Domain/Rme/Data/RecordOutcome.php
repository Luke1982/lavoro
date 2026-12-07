<?php

namespace App\Domain\Rme\Data;

/**
 * What RME did with one meetmiddel: taken in, or refused with its reason.
 */
final class RecordOutcome
{
    public function __construct(
        public readonly Identity $identity,
        public readonly bool $accepted,
        public readonly ?string $message,
    ) {}
}

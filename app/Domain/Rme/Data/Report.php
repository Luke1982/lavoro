<?php

namespace App\Domain\Rme\Data;

use App\Domain\Rme\RmeProcess;

/**
 * An answer from RME about one file that was sent.
 *
 * Either a processing report, with an outcome per meetmiddel, or a rejection of
 * the whole file, with its reason and no outcomes: nothing in it was processed.
 * $reference names the file it answers (the verwerkingscode Lavoro gave it).
 */
final class Report
{
    public const PROCESSING = 'processing';

    public const REJECTION = 'rejection';

    /** A file RME offered that could not be read: kept to be looked at, never applied. */
    public const UNREADABLE = 'unreadable';

    /** @param  array<int, RecordOutcome>  $outcomes */
    public function __construct(
        public readonly string $kind,
        public readonly string $remote_name,
        public readonly string $contents,
        public readonly ?RmeProcess $process,
        public readonly ?string $reference,
        public readonly array $outcomes = [],
        public readonly ?string $rejection = null,
    ) {}

    public function isRejection(): bool
    {
        return $this->kind === self::REJECTION;
    }
}

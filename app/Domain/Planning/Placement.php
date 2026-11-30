<?php

namespace App\Domain\Planning;

use Carbon\CarbonImmutable;

/**
 * Where an appointment would be and who would be on it: what every way of
 * placing one hands to AppointmentCollisions.
 */
final class Placement
{
    /**
     * @param  array<int, int>  $crew_ids  Everybody who would be on it.
     * @param  array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>  $windows  Where it would be: one, or one per copy.
     * @param  ?int  $ignoring_event_id  The appointment being placed, when it already exists: it is never in its own way.
     * @param  array<int, array{diverging_start: string, diverging_end: string}>  $diverging_times  By user id.
     * @param  ?array<int, int>  $asked_ids  Whose diary is asked about, when not the whole crew: whoever is new on it.
     * @param  bool  $movable  Whether it can go at another time instead. A copy keeps the times of what it copies.
     */
    public function __construct(
        public readonly array $crew_ids,
        public readonly array $windows,
        public readonly ?int $ignoring_event_id = null,
        public readonly array $diverging_times = [],
        public readonly ?array $asked_ids = null,
        public readonly bool $movable = true,
    ) {}

    /** An appointment at one stretch of time, which could go at another time instead. */
    public static function at(
        array $crew_ids,
        CarbonImmutable $starts_at,
        CarbonImmutable $ends_at,
        ?int $ignoring_event_id = null,
        array $diverging_times = [],
    ): self {
        return new self(array_map('intval', $crew_ids), [[$starts_at, $ends_at]], $ignoring_event_id, $diverging_times);
    }

    /** @return array<int, int> */
    public function askedIds(): array
    {
        return $this->asked_ids ?? $this->crew_ids;
    }
}

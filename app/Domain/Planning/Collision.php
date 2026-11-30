<?php

namespace App\Domain\Planning;

use JsonSerializable;

/**
 * What an appointment would land on, named the way the person placing it may
 * read it, and the nearest time the same day where it would fit instead.
 */
final class Collision implements JsonSerializable
{
    /**
     * @param  array<int, string>  $appointments  One sentence each: 'Bas: "Onderhoud" (Klant BV) op wo 2 dec 09:00–10:00'.
     * @param  ?array{start: string, end: string, label: string}  $alternative  In UTC as the planner sends times, with the label to show.
     */
    public function __construct(
        public readonly array $appointments,
        public readonly ?array $alternative = null,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}

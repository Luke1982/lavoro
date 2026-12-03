<?php

namespace App\Domain\Assistant\Reading;

use Attribute;

/**
 * What a kind of record is in this business and how a person recognises one,
 * written next to the model, for the assistant's catalogue (Catalogue).
 *
 * Everything else in a kind's block is generated: the states from
 * assistantStates(), the fields from the timeline's maps, what it belongs to
 * and has from the relations. So only these two sentences are written by hand,
 * and each has to pass one test: it belongs in the manual for a new planner,
 * true whether or not there is an assistant. No tool names, no field names
 * meant as instructions, no fix for one question someone asked once.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Concept
{
    public function __construct(
        public readonly string $what,
        public readonly string $recognised_by,
    ) {}

    /** @param  class-string  $class */
    public static function of(string $class): ?self
    {
        $attributes = (new \ReflectionClass($class))->getAttributes(self::class);

        return $attributes === [] ? null : $attributes[0]->newInstance();
    }
}

<?php

namespace App\Domain\Rme;

use App\Domain\Rme\Data\FieldRule;
use App\Domain\Rme\Data\RmeRecord;
use App\Exceptions\Refusal;

/**
 * Whether a record can go the way the customer reaches RME: the first field that
 * is missing, too long or holds what the other side refuses, in the order the
 * gateway lists them. A keuring that cannot go is held with that reason; it never
 * goes half filled or cut short.
 */
final class RecordCheck
{
    /**
     * The writers' last line of defence: RecordBuilder held what does not fit with
     * the same rules, so this only fails when something changed in between.
     *
     * @param  array<int, FieldRule>  $rules
     */
    public static function assert(RmeRecord $record, array $rules): void
    {
        $problem = self::problem($record, $rules);

        if ($problem !== null) {
            throw new Refusal($problem);
        }
    }

    /** @param  array<int, FieldRule>  $rules */
    public static function problem(RmeRecord $record, array $rules): ?string
    {
        foreach ($rules as $rule) {
            $problem = $rule->problem($record);

            if ($problem !== null) {
                return $problem;
            }
        }

        return null;
    }
}

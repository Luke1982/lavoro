<?php

namespace App\Enums;

/** Which rule of a maximum fault counts when it has more than one. */
enum FaultCombine: string
{
    case strictest = 'strictest';
    case widest = 'widest';

    /** @param  array<int, float>  $allowances */
    public function pick(array $allowances): ?float
    {
        if ($allowances === []) {
            return null;
        }

        return $this === self::widest ? max($allowances) : min($allowances);
    }
}

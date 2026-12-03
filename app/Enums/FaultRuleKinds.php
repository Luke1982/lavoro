<?php

namespace App\Enums;

/**
 * How one rule of a maximum fault is given: as a percentage of the keurpunt's
 * nominal value, or as an amount in the keurpunt's own unit.
 */
enum FaultRuleKinds: string
{
    case relative = 'relative';
    case absolute = 'absolute';

    /** The fault this rule allows at a nominal value. */
    public function allowance(float $value, float $nominal): float
    {
        return $this === self::relative ? abs($nominal) * $value / 100 : $value;
    }
}

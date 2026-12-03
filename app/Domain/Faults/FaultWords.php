<?php

namespace App\Domain\Faults;

use App\Enums\FaultCombine;
use App\Enums\FaultRuleKinds;

/**
 * Maximum faults in the words the editor uses, for whoever reads them without
 * the canvas: "8% of 1 bar, ruimste wint", "8,5 tot 10,5 bar". The editor
 * writes the same sentences in faultEditor.js, so the assistant and the screen
 * say the same thing.
 */
final class FaultWords
{
    /** Each verdict of FaultEvaluator as a person says it. */
    public const STATUS = [
        FaultEvaluator::OK => 'binnen de afwijking',
        FaultEvaluator::FAIL => 'buiten de afwijking',
        FaultEvaluator::OPEN => 'nog niet afgelezen',
        FaultEvaluator::NONE => 'geen maximale afwijking',
        FaultEvaluator::DORMANT => 'wacht: een van de twee zit in een groep',
    ];

    /** A rule set (FaultConfig) in a few words, or null when it has no rules. */
    public static function rules(array $set, ?string $unit): ?string
    {
        $parts = array_map(
            fn (array $rule) => $rule['kind'] === FaultRuleKinds::relative
                ? FaultNumber::format($rule['value']) . '%'
                : self::amount($rule['value'], $unit),
            $set['rules'],
        );

        if (count($parts) < 2) {
            return $parts[0] ?? null;
        }

        return implode(' of ', $parts) . (($set['combine'] ?? FaultCombine::strictest) === FaultCombine::widest ? ', ruimste wint' : ', strengste wint');
    }

    /** "9,5 bar". */
    public static function amount(?float $value, ?string $unit): ?string
    {
        return $value === null ? null : trim(FaultNumber::format($value) . ' ' . $unit);
    }

    /** "8,5 tot 10,5 bar": what a keurpunt judged by FaultEvaluator may read, or null when it has no fault. */
    public static function range(array $judged): ?string
    {
        if ($judged['min'] === null) {
            return null;
        }

        return FaultNumber::format($judged['min']) . ' tot ' . self::amount($judged['max'], $judged['unit']);
    }
}

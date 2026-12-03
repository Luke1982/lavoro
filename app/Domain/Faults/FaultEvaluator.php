<?php

namespace App\Domain\Faults;

use App\Enums\FaultCombine;

/**
 * Judges readings against the maximum faults of a fault set (FaultConfig).
 *
 * A keurpunt inside a group has the group's fault and only that one; a loose
 * keurpunt has its own. A percentage is of the nominal value; of more rules the
 * set's `combine` picks the strictest or the widest. A keurpunt without a
 * nominal value, or without rules, has no fault and is never judged.
 *
 * A comparison holds the difference between two faults (reading minus nominal)
 * to at most its own rules, worked out on the nominal value of the pair. Between
 * groups the pairs are the keurpunten of equal nominal value and unit; a
 * keurpunt without a partner is listed, not judged. A comparison of two loose
 * keurpunten waits while either of them is inside a group: it is kept, and
 * counts again once both stand alone.
 */
final class FaultEvaluator
{
    public const OK = 'ok';

    public const FAIL = 'fail';

    public const OPEN = 'open';

    public const NONE = 'none';

    public const DORMANT = 'dormant';

    /** Room for the rounding of a float: 8,4 is inside 8 ± 0,4. */
    private const EPSILON = 1e-9;

    /**
     * @param  array<int, ?float>  $readings  by service_check_id
     * @return array{checks: array<int, array>, comparisons: array<int, array>, fault_count: int}
     */
    public function evaluate(FaultConfig $config, array $readings): array
    {
        $checks = [];
        foreach ($config->checks as $id => $check) {
            $checks[$id] = $this->judgeCheck($config, $check, $readings[$id] ?? null);
        }

        $comparisons = [];
        foreach ($config->comparisons as $comparison) {
            $comparisons[] = $comparison['kind'] === 'group'
                ? $this->judgeGroups($config, $comparison, $checks)
                : $this->judgeLoose($config, $comparison, $checks);
        }

        return ['checks' => $checks, 'comparisons' => $comparisons, 'fault_count' => self::countFaults($checks, $comparisons)];
    }

    /** Readings outside their fault, and pairs that differ too much: each counts once. */
    public static function countFaults(array $checks, array $comparisons): int
    {
        return collect($checks)->where('status', self::FAIL)->count()
            + collect($comparisons)->sum(fn ($comparison) => collect($comparison['pairs'])->where('status', self::FAIL)->count());
    }

    /** The fault a rule set allows at a nominal value, or null when it has no rules. */
    public function allowance(array $set, float $nominal): ?float
    {
        $allowances = array_map(
            fn ($rule) => $rule['kind']->allowance($rule['value'], $nominal),
            $set['rules'],
        );

        return ($set['combine'] ?? FaultCombine::strictest)->pick($allowances);
    }

    private function judgeCheck(FaultConfig $config, array $check, ?float $reading): array
    {
        $group = $check['group'] !== null ? ($config->groups[$check['group']] ?? null) : null;
        $set = $group ? $group['set'] : $check['own'];
        $nominal = $check['nominal'];
        $tolerance = $nominal === null ? null : $this->allowance($set, $nominal);

        $status = match (true) {
            $tolerance === null => self::NONE,
            $reading === null => self::OPEN,
            abs($reading - $nominal) <= $tolerance + self::EPSILON => self::OK,
            default => self::FAIL,
        };

        return [
            'service_check_id' => $check['service_check_id'],
            'name' => $check['name'],
            'nominal' => $nominal,
            'unit' => $check['unit'],
            'unit_id' => $check['unit_id'],
            'label' => $check['label'],
            'source' => $group ? 'group' : ($tolerance !== null ? 'own' : null),
            'group' => $group ? ['key' => $group['key'], 'name' => $group['name']] : null,
            'has_dormant_own' => $group !== null && $check['own']['rules'] !== [],
            'tolerance' => $tolerance,
            'min' => $tolerance === null ? null : $nominal - $tolerance,
            'max' => $tolerance === null ? null : $nominal + $tolerance,
            'reading' => $reading,
            'deviation' => $reading === null || $nominal === null ? null : $reading - $nominal,
            'status' => $status,
        ];
    }

    private function judgeLoose(FaultConfig $config, array $comparison, array $checks): array
    {
        $first = $checks[$comparison['first']];
        $second = $checks[$comparison['second']];
        $dormant = $first['group'] !== null || $second['group'] !== null;

        return $this->comparisonResult($comparison, $config, [
            $this->judgePair($comparison['set'], $first, $second, $dormant),
        ], []);
    }

    private function judgeGroups(FaultConfig $config, array $comparison, array $checks): array
    {
        $in = fn (string $key) => array_values(array_filter($checks, fn ($check) => ($check['group']['key'] ?? null) === $key));
        $firsts = $in($comparison['first']);
        $seconds = $in($comparison['second']);

        $pairs = [];
        $unpaired = [];
        $used = [];
        foreach ($firsts as $first) {
            $partner = null;
            foreach ($seconds as $index => $second) {
                if (!isset($used[$index]) && $this->samePoint($first, $second)) {
                    $partner = $second;
                    $used[$index] = true;
                    break;
                }
            }

            if ($partner === null) {
                $unpaired[] = $first['label'];

                continue;
            }

            $pairs[] = $this->judgePair($comparison['set'], $first, $partner, false);
        }

        foreach ($seconds as $index => $second) {
            if (!isset($used[$index])) {
                $unpaired[] = $second['label'];
            }
        }

        return $this->comparisonResult($comparison, $config, $pairs, $unpaired);
    }

    private function judgePair(array $set, array $first, array $second, bool $dormant): array
    {
        $nominal = $first['nominal'] ?? $second['nominal'];
        $max = $nominal === null ? null : $this->allowance($set, $nominal);
        $difference = $first['deviation'] === null || $second['deviation'] === null
            ? null
            : abs($first['deviation'] - $second['deviation']);

        $status = match (true) {
            $dormant => self::DORMANT,
            $max === null => self::NONE,
            $difference === null => self::OPEN,
            $difference <= $max + self::EPSILON => self::OK,
            default => self::FAIL,
        };

        return [
            'first' => $first['service_check_id'],
            'second' => $second['service_check_id'],
            'first_label' => $first['label'],
            'second_label' => $second['label'],
            'nominal' => $nominal,
            'unit' => $first['unit'] ?? $second['unit'],
            'first_deviation' => $first['deviation'],
            'second_deviation' => $second['deviation'],
            'max' => $max,
            'difference' => $difference,
            'status' => $status,
        ];
    }

    private function comparisonResult(array $comparison, FaultConfig $config, array $pairs, array $unpaired): array
    {
        $name = fn ($end) => $comparison['kind'] === 'group'
            ? ($config->groups[$end]['name'] ?? '')
            : $config->checks[$end]['label'];

        $statuses = collect($pairs)->pluck('status');

        return [
            'key' => $comparison['key'],
            'kind' => $comparison['kind'],
            'first' => $comparison['first'],
            'second' => $comparison['second'],
            'first_name' => $name($comparison['first']),
            'second_name' => $name($comparison['second']),
            'pairs' => $pairs,
            'unpaired' => $unpaired,
            'status' => match (true) {
                $statuses->isEmpty() => self::NONE,
                $statuses->contains(self::DORMANT) => self::DORMANT,
                $statuses->contains(self::FAIL) => self::FAIL,
                $statuses->every(fn ($status) => $status === self::OK) => self::OK,
                default => self::OPEN,
            },
        ];
    }

    /** Two keurpunten of two groups that measure the same thing: equal nominal value, same unit. */
    private function samePoint(array $first, array $second): bool
    {
        return $first['nominal'] !== null
            && $second['nominal'] !== null
            && abs($first['nominal'] - $second['nominal']) < self::EPSILON
            && $first['unit_id'] === $second['unit_id'];
    }
}

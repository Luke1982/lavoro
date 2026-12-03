<?php

namespace App\Domain\Faults;

use App\Enums\FaultCombine;
use App\Enums\FaultRuleKinds;
use App\Models\FaultCheck;
use App\Models\FaultComparison;
use App\Models\FaultGroup;
use App\Models\FaultRule;
use App\Models\FaultSet;
use App\Models\ProductType;
use App\Models\ServiceCheck;
use Illuminate\Support\Collection;

/**
 * The maximum faults of one fault set, as plain data: the numeric keurpunten
 * with their nominal value, unit and own fault, the groups with theirs, and the
 * comparisons. Read from the database for a keuring, or from the canvas while it
 * is being drawn, so a trial run on the canvas is worked out by exactly the code
 * that judges a real keuring (FaultEvaluator).
 *
 * A rule set is ['combine' => FaultCombine, 'rules' => [['kind' => FaultRuleKinds, 'value' => float]]].
 */
final class FaultConfig
{
    /**
     * @param  array<int, array{service_check_id: int, name: string, label: string, nominal: ?float, unit: ?string, unit_id: ?int, group: ?string, own: array}>  $checks  by service_check_id
     * @param  array<string, array{key: string, name: string, set: array}>  $groups  by key
     * @param  array<int, array{key: string, kind: string, first: string|int, second: string|int, set: array}>  $comparisons
     */
    public function __construct(
        public readonly array $checks,
        public readonly array $groups,
        public readonly array $comparisons,
    ) {}

    /** The faults a machine of this product type is judged by: those of its set, or none. */
    public static function forProductType(?ProductType $product_type): self
    {
        $set = FaultSet::forProductType($product_type);

        return $set === null ? new self([], [], []) : self::forSet($set);
    }

    public static function forSet(FaultSet $set): self
    {
        $groups = $set->faultGroups()->with('rules')->get();
        $fault_checks = $set->faultChecks()->with('rules')->get()->keyBy('service_check_id');
        $comparisons = $set->faultComparisons()->with('rules')->get();

        $checks = [];
        foreach ($set->numericChecks() as $check) {
            $fault_check = $fault_checks->get($check->id);
            $checks[$check->id] = self::check(
                $check,
                $fault_check?->fault_group_id ? self::groupKey($fault_check->fault_group_id) : null,
                $fault_check ? self::setOf($fault_check) : self::emptySet(),
            );
        }

        return new self(
            $checks,
            $groups->mapWithKeys(fn (FaultGroup $group) => [self::groupKey($group->id) => [
                'key' => self::groupKey($group->id),
                'name' => $group->name,
                'set' => self::setOf($group),
            ]])->all(),
            $comparisons->map(function (FaultComparison $comparison) use ($fault_checks) {
                $ends = self::comparisonEnds($comparison, $fault_checks);

                return $ends === null ? null : [...$ends, 'set' => self::setOf($comparison)];
            })->filter()->values()->all(),
        );
    }

    /**
     * The canvas as the editor sends it (FaultCanvasUpdateRequest has checked
     * its shape): groups by the editor's own keys, keurpunten by service check id.
     */
    public static function fromCanvas(FaultSet $set, array $canvas): self
    {
        $placed = collect($canvas['checks'] ?? [])->keyBy('service_check_id');
        $group_keys = collect($canvas['groups'] ?? [])->pluck('key')->map(fn ($key) => (string) $key)->all();

        $checks = [];
        foreach ($set->numericChecks() as $check) {
            $entry = $placed->get($check->id);
            $group = $entry['group'] ?? null;
            $checks[$check->id] = self::check(
                $check,
                $group !== null && in_array((string) $group, $group_keys, true) ? (string) $group : null,
                $entry ? self::setFromInput($entry) : self::emptySet(),
            );
        }

        $groups = [];
        foreach ($canvas['groups'] ?? [] as $group) {
            $groups[(string) $group['key']] = [
                'key' => (string) $group['key'],
                'name' => (string) $group['name'],
                'set' => self::setFromInput($group),
            ];
        }

        $comparisons = [];
        foreach ($canvas['comparisons'] ?? [] as $index => $comparison) {
            $kind = $comparison['kind'];
            $first = $kind === 'group' ? (string) $comparison['first'] : (int) $comparison['first'];
            $second = $kind === 'group' ? (string) $comparison['second'] : (int) $comparison['second'];
            $known = $kind === 'group'
                ? isset($groups[$first], $groups[$second])
                : isset($checks[$first], $checks[$second]);

            if ($known && $first !== $second) {
                $comparisons[] = [
                    'key' => (string) ($comparison['key'] ?? 'new' . $index),
                    'kind' => $kind,
                    'first' => $first,
                    'second' => $second,
                    'set' => self::setFromInput($comparison),
                ];
            }
        }

        return new self($checks, $groups, $comparisons);
    }

    public static function groupKey(int $id): string
    {
        return 'g' . $id;
    }

    public static function emptySet(): array
    {
        return ['combine' => FaultCombine::strictest, 'rules' => []];
    }

    /** @param  array{combine?: string, rules?: array<int, array{kind: string, value: mixed}>}  $input */
    public static function setFromInput(array $input): array
    {
        return [
            'combine' => FaultCombine::tryFrom((string) ($input['combine'] ?? '')) ?? FaultCombine::strictest,
            'rules' => collect($input['rules'] ?? [])
                ->map(fn ($rule) => [
                    'kind' => FaultRuleKinds::tryFrom((string) ($rule['kind'] ?? '')),
                    'value' => FaultNumber::parse($rule['value'] ?? null),
                ])
                ->filter(fn ($rule) => $rule['kind'] !== null && $rule['value'] !== null)
                ->values()
                ->all(),
        ];
    }

    private static function setOf(FaultGroup|FaultCheck|FaultComparison $owner): array
    {
        return [
            'combine' => $owner->combine ?? FaultCombine::strictest,
            'rules' => $owner->rules->map(fn (FaultRule $rule) => [
                'kind' => $rule->kind,
                'value' => $rule->value,
            ])->all(),
        ];
    }

    private static function check(ServiceCheck $check, ?string $group, array $own): array
    {
        return [
            'service_check_id' => $check->id,
            'name' => $check->name,
            'label' => $check->nominal === null ? $check->name : $check->name . ' · ' . $check->nominalLabel(),
            'nominal' => $check->nominal,
            'unit' => $check->unit,
            'unit_id' => $check->measurement_unit_id,
            'group' => $group,
            'own' => $own,
        ];
    }

    /**
     * A stored comparison as the canvas names it: its key, whether it joins
     * groups or loose keurpunten, and its two ends, a group's key or a
     * keurpunt's service check id. Null when an end is no longer on the canvas.
     *
     * @param  Collection<int, FaultCheck>  $fault_checks  the set's, by service check id
     * @return array{key: string, kind: string, first: string|int, second: string|int}|null
     */
    public static function comparisonEnds(FaultComparison $comparison, Collection $fault_checks): ?array
    {
        $end = fn (string $type, int $id) => $type === FaultGroup::class
            ? self::groupKey($id)
            : $fault_checks->firstWhere('id', $id)?->service_check_id;

        $first = $end($comparison->first_type, $comparison->first_id);
        $second = $end($comparison->second_type, $comparison->second_id);

        return $first === null || $second === null ? null : [
            'key' => 'c' . $comparison->id,
            'kind' => $comparison->first_type === FaultGroup::class ? 'group' : 'check',
            'first' => $first,
            'second' => $second,
        ];
    }
}

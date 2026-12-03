<?php

namespace App\Domain\Faults;

use App\Domain\Signals\Faults\FaultSetChanged;
use App\Domain\Signals\Signals;
use App\Enums\FaultCombine;
use App\Models\FaultCheck;
use App\Models\FaultComparison;
use App\Models\FaultGroup;
use App\Models\FaultRule;
use App\Models\FaultSet;
use App\Models\ServiceCheck;
use Illuminate\Support\Facades\DB;

/**
 * The canvas of one fault set: what the editor opens with, and saving
 * what it sends back. A save replaces the whole canvas; groups and comparisons
 * arrive under the editor's own keys and are stored under new ids.
 */
final class FaultCanvas
{
    private const COLUMN_WIDTH = 190;

    private const ROW_HEIGHT = 130;

    private const COLUMNS = 5;

    /** @return array{checks: array, groups: array, comparisons: array} */
    public function forEditor(FaultSet $set): array
    {
        $groups = $set->faultGroups()->with('rules')->get();
        $fault_checks = $set->faultChecks()->with('rules')->get()->keyBy('service_check_id');
        $comparisons = $set->faultComparisons()->with('rules')->get();

        $unplaced = 0;
        $checks = $set->numericChecks()->map(function (ServiceCheck $check) use ($fault_checks, &$unplaced) {
            $fault_check = $fault_checks->get($check->id);
            [$x, $y] = $fault_check ? [$fault_check->x, $fault_check->y] : $this->slot($unplaced++);

            return [
                'service_check_id' => $check->id,
                'name' => $check->name,
                'nominal' => $check->nominal,
                'unit' => $check->unit,
                'unit_id' => $check->measurement_unit_id,
                'check_group' => $check->group?->name,
                'group' => $fault_check?->fault_group_id ? FaultConfig::groupKey($fault_check->fault_group_id) : null,
                'combine' => ($fault_check?->combine ?? FaultCombine::strictest)->value,
                'rules' => $fault_check ? $this->rulesFor($fault_check) : [],
                'x' => $x,
                'y' => $y,
            ];
        })->values()->all();

        return [
            'checks' => $checks,
            'groups' => $groups->map(fn (FaultGroup $group) => [
                'key' => FaultConfig::groupKey($group->id),
                'name' => $group->name,
                'combine' => $group->combine->value,
                'rules' => $this->rulesFor($group),
                'x' => $group->x,
                'y' => $group->y,
                'width' => $group->width,
                'height' => $group->height,
                'tint' => $group->tint,
            ])->values()->all(),
            'comparisons' => $comparisons->map(function (FaultComparison $comparison) use ($fault_checks) {
                $ends = FaultConfig::comparisonEnds($comparison, $fault_checks);

                return $ends === null ? null : [
                    ...$ends,
                    'combine' => $comparison->combine->value,
                    'rules' => $this->rulesFor($comparison),
                ];
            })->filter()->values()->all(),
        ];
    }

    /** @return array{0: int, 1: int} where the nth keurpunt not yet on the canvas starts: rows of five from the top left */
    private function slot(int $index): array
    {
        return [
            40 + ($index % self::COLUMNS) * self::COLUMN_WIDTH,
            40 + intdiv($index, self::COLUMNS) * self::ROW_HEIGHT,
        ];
    }

    /**
     * Stores the canvas as sent. Comparisons that break the rules of the canvas
     * (a loose keurpunt against a group, a group against itself) were refused by
     * the request; a loose comparison whose keurpunt now lies in a group is kept,
     * and waits (FaultEvaluator).
     */
    public function save(FaultSet $set, array $canvas): void
    {
        DB::transaction(function () use ($set, $canvas) {
            $this->clear($set);

            $group_ids = [];
            foreach ($canvas['groups'] ?? [] as $group) {
                $model = FaultGroup::create([
                    'fault_set_id' => $set->id,
                    'name' => $group['name'],
                    'combine' => $group['combine'] ?? FaultCombine::strictest->value,
                    'x' => (int) round($group['x']),
                    'y' => (int) round($group['y']),
                    'width' => (int) round($group['width']),
                    'height' => (int) round($group['height']),
                    'tint' => (int) ($group['tint'] ?? 0),
                ]);
                $this->storeRules($model, $group['rules'] ?? []);
                $group_ids[(string) $group['key']] = $model->id;
            }

            $numeric = $set->numericChecksQuery()->pluck('id')->all();
            $check_ids = [];
            foreach ($canvas['checks'] ?? [] as $check) {
                if (!in_array((int) $check['service_check_id'], $numeric, true)) {
                    continue;
                }

                $model = FaultCheck::create([
                    'fault_set_id' => $set->id,
                    'service_check_id' => (int) $check['service_check_id'],
                    'fault_group_id' => isset($check['group']) ? ($group_ids[(string) $check['group']] ?? null) : null,
                    'combine' => $check['combine'] ?? FaultCombine::strictest->value,
                    'x' => (int) round($check['x']),
                    'y' => (int) round($check['y']),
                ]);
                $this->storeRules($model, $check['rules'] ?? []);
                $check_ids[(int) $check['service_check_id']] = $model->id;
            }

            foreach ($canvas['comparisons'] ?? [] as $comparison) {
                $is_group = $comparison['kind'] === 'group';
                $first = $is_group ? ($group_ids[(string) $comparison['first']] ?? null) : ($check_ids[(int) $comparison['first']] ?? null);
                $second = $is_group ? ($group_ids[(string) $comparison['second']] ?? null) : ($check_ids[(int) $comparison['second']] ?? null);

                if ($first === null || $second === null || $first === $second) {
                    continue;
                }

                $type = $is_group ? FaultGroup::class : FaultCheck::class;
                $model = FaultComparison::create([
                    'fault_set_id' => $set->id,
                    'first_type' => $type,
                    'first_id' => $first,
                    'second_type' => $type,
                    'second_id' => $second,
                    'combine' => $comparison['combine'] ?? FaultCombine::strictest->value,
                ]);
                $this->storeRules($model, $comparison['rules'] ?? []);
            }

            Signals::dispatch(new FaultSetChanged(
                $set,
                $set->productTypes()->pluck('product_types.id')->all(),
                $set->products()->pluck('products.id')->all(),
            ));
        });
    }

    /** Takes everything off the canvas: groups, keurpunten, comparisons and their rules. */
    public function clear(FaultSet $set): void
    {
        $owners = [
            FaultGroup::class => $set->faultGroups()->pluck('id'),
            FaultCheck::class => $set->faultChecks()->pluck('id'),
            FaultComparison::class => $set->faultComparisons()->pluck('id'),
        ];

        foreach ($owners as $type => $ids) {
            FaultRule::where('ruleable_type', $type)->whereIn('ruleable_id', $ids)->delete();
        }

        FaultComparison::where('fault_set_id', $set->id)->delete();
        FaultCheck::where('fault_set_id', $set->id)->delete();
        FaultGroup::where('fault_set_id', $set->id)->delete();
    }

    private function storeRules(FaultGroup|FaultCheck|FaultComparison $owner, array $rules): void
    {
        foreach (FaultConfig::setFromInput(['rules' => $rules])['rules'] as $order => $rule) {
            $owner->rules()->create([
                'kind' => $rule['kind']->value,
                'value' => $rule['value'],
                'order' => $order,
            ]);
        }
    }

    private function rulesFor(FaultGroup|FaultCheck|FaultComparison $owner): array
    {
        return $owner->rules->map(fn (FaultRule $rule) => [
            'kind' => $rule->kind->value,
            'value' => FaultNumber::format($rule->value),
        ])->values()->all();
    }
}

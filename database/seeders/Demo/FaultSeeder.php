<?php

namespace Database\Seeders\Demo;

use App\Domain\Faults\FaultCanvas;
use App\Domain\Faults\FaultSets;
use App\Domain\Faults\ServiceJobFaults;
use App\Enums\FaultCombine;
use App\Enums\ServiceCheckTypes;
use App\Models\FaultSet;
use App\Models\MeasurementUnit;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ServiceCheck;
use App\Models\ServiceJob;

/**
 * Nominal values, units and maximum faults for the demo, through the same
 * code the canvas saves with, and every keuring judged by them. Finds its
 * product types and keurpunten by name, so it also runs on a demo that was
 * installed before there were faults; a nominal value or a set someone made
 * there already is left alone.
 */
class FaultSeeder
{
    private const CHECK = ['width' => 176, 'height' => 92];

    private const GAP = 24;

    public function __construct(
        private DemoContext $context,
        private FaultSets $sets,
        private FaultCanvas $canvas,
        private ServiceJobFaults $faults,
    ) {}

    public function run(): void
    {
        $data = $this->context->data('faults');
        $checks = ServiceCheck::where('type', ServiceCheckTypes::number->name)->get()->keyBy('name');
        $ids = $checks->map->id->all();
        $units = MeasurementUnit::pluck('id', 'symbol');

        foreach ($data['nominals'] as $question => [$nominal, $symbol]) {
            $check = $checks->get($question);
            if ($check && $check->nominal === null) {
                $check->update(['nominal' => $nominal, 'measurement_unit_id' => $units[$symbol] ?? null]);
            }
        }

        foreach ($data['sets'] as $name => $set) {
            $type_ids = $this->free(ProductType::whereIn('name', $set['types'] ?? [])->pluck('id')->all(), 'productTypes');
            $product_ids = $this->free(Product::whereIn('model', $set['products'] ?? [])->pluck('id')->all(), 'products');
            if ($type_ids === [] && $product_ids === []) {
                continue;
            }
            $this->canvas->save($this->sets->create($name, $type_ids, $product_ids), $this->layout($set, $ids));
        }

        ServiceJob::query()->chunkById(100, fn ($jobs) => $jobs->each(fn (ServiceJob $job) => $this->faults->recount($job)));
    }

    /**
     * Groups side by side along the top, each a row of its keurpunten; the
     * loose keurpunten in a row below them.
     *
     * @param  array<string, int>  $ids  service check id by question
     */
    private function layout(array $set, array $ids): array
    {
        $groups = [];
        $checks = [];
        $x = 40;

        foreach (array_keys($set['groups']) as $index => $name) {
            $group = $set['groups'][$name];
            $width = count($group['checks']) * (self::CHECK['width'] + self::GAP) + self::GAP;
            $key = 'g' . $index;
            $groups[] = [
                'key' => $key, 'name' => $name, 'x' => $x, 'y' => 40, 'width' => $width, 'height' => self::CHECK['height'] + 80,
                'tint' => $index, 'combine' => $group['combine'] ?? FaultCombine::strictest->value, 'rules' => $this->rules($group['rules']),
            ];

            foreach ($group['checks'] as $position => $question) {
                $checks[] = [
                    'service_check_id' => $ids[$question], 'group' => $key,
                    'x' => $x + self::GAP + $position * (self::CHECK['width'] + self::GAP), 'y' => 40 + 56,
                    'combine' => FaultCombine::strictest->value, 'rules' => [],
                ];
            }

            $x += $width + 60;
        }

        $y = $groups === [] ? 40 : 40 + self::CHECK['height'] + 80 + 60;
        foreach (array_keys($set['loose']) as $position => $question) {
            $checks[] = [
                'service_check_id' => $ids[$question], 'group' => null,
                'x' => 40 + $position * (self::CHECK['width'] + 80), 'y' => $y,
                'combine' => FaultCombine::strictest->value, 'rules' => $this->rules($set['loose'][$question]),
            ];
        }

        $comparisons = array_map(fn (array $comparison) => [
            'kind' => 'check', 'first' => $ids[$comparison[0]], 'second' => $ids[$comparison[1]],
            'combine' => FaultCombine::strictest->value, 'rules' => $this->rules($comparison[2]),
        ], $set['comparisons']);

        return ['groups' => $groups, 'checks' => $checks, 'comparisons' => $comparisons];
    }

    /**
     * A product type, and a product, has one set: one already in a set someone made stays there.
     *
     * @param  'productTypes'|'products'  $relation
     */
    private function free(array $ids, string $relation): array
    {
        $taken = FaultSet::with($relation . ':id')->get()->flatMap(fn (FaultSet $set) => $set->{$relation}->pluck('id'))->all();

        return array_values(array_diff($ids, $taken));
    }

    /** @param  array<int, array{0: string, 1: float|int}>  $rules */
    private function rules(array $rules): array
    {
        return array_map(fn (array $rule) => ['kind' => $rule[0], 'value' => $rule[1]], $rules);
    }
}

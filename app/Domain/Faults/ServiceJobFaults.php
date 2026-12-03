<?php

namespace App\Domain\Faults;

use App\Enums\ServiceCheckTypes;
use App\Models\ProductType;
use App\Models\ServiceCheckInstance;
use App\Models\ServiceJob;

/**
 * A keuring's readings judged against the fault set of its machine's product
 * type, and the number of them outside their maximum fault, kept on the
 * keuring as fault_count for Periodieke controles.
 *
 * Remembers each product type's faults for as long as it lives, so judging a
 * hundred keuringen of one type reads the set once: resolve a fresh one for
 * work that may change the faults on the way.
 */
final class ServiceJobFaults
{
    /** @var array<int, FaultConfig> by product type id */
    private array $configs = [];

    public function __construct(private readonly FaultEvaluator $evaluator) {}

    /** @return array{checks: array<int, array>, comparisons: array<int, array>, fault_count: int} */
    public function evaluate(ServiceJob $job): array
    {
        $job->loadMissing('asset.product.productType', 'checkInstances.serviceCheck');

        $readings = $job->checkInstances
            ->filter(fn (ServiceCheckInstance $instance) => $instance->serviceCheck?->type === ServiceCheckTypes::number->name)
            ->mapWithKeys(fn (ServiceCheckInstance $instance) => [
                $instance->service_check_id => FaultNumber::parse($instance->description),
            ])
            ->all();

        $result = $this->evaluator->evaluate($this->configFor($job->asset?->product?->productType), $readings);

        $on_job = array_keys($readings);
        $result['checks'] = array_intersect_key($result['checks'], array_flip($on_job));
        $result['comparisons'] = array_values(array_filter(array_map(function (array $comparison) use ($on_job) {
            $comparison['pairs'] = array_values(array_filter(
                $comparison['pairs'],
                fn ($pair) => in_array($pair['first'], $on_job, true) && in_array($pair['second'], $on_job, true),
            ));

            return $comparison;
        }, $result['comparisons']), fn ($comparison) => $comparison['pairs'] !== []));

        $result['fault_count'] = FaultEvaluator::countFaults($result['checks'], $result['comparisons']);

        return $result;
    }

    private function configFor(?ProductType $product_type): FaultConfig
    {
        if ($product_type === null) {
            return FaultConfig::forProductType(null);
        }

        return $this->configs[$product_type->id] ??= FaultConfig::forProductType($product_type);
    }

    /**
     * Works the count out again and stores it. A derived number, so it is written
     * past the model: it is not a change anybody made and has no place in the trail.
     */
    public function recount(ServiceJob $job): int
    {
        $count = $this->evaluate($job)['fault_count'];

        if ((int) $job->fault_count !== $count) {
            ServiceJob::whereKey($job->id)->update(['fault_count' => $count]);
            $job->fault_count = $count;
            $job->syncOriginalAttribute('fault_count');
        }

        return $count;
    }

    /** "Sensor A · 7.000 N; Sensor A en Sensor B · 1.000 N": what is outside, for a refusal. */
    public function describeFailures(array $result): string
    {
        $checks = collect($result['checks'])->where('status', FaultEvaluator::FAIL)->pluck('label');
        $pairs = collect($result['comparisons'])->flatMap(fn ($comparison) => collect($comparison['pairs'])
            ->where('status', FaultEvaluator::FAIL)
            ->map(fn ($pair) => $pair['first_label'] . ' tegen ' . $pair['second_label']));

        return $checks->concat($pairs)->implode('; ');
    }
}

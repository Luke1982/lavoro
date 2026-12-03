<?php

namespace App\Domain\Tools\Read;

use App\Domain\Faults\FaultBlocking;
use App\Domain\Faults\FaultConfig;
use App\Domain\Faults\FaultEvaluator;
use App\Domain\Faults\FaultWords;
use App\Domain\Faults\ServiceJobFaults;
use App\Domain\Tools\Tool;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolProfile;
use App\Domain\Tools\ToolResult;
use App\Models\FaultSet;
use App\Models\ServiceJob;
use App\Models\User;

/**
 * The maximum faults in words: the sets there are, one set's rules per
 * keurpunt, group and comparison, and for a keuring which readings fall outside
 * and what that holds back. Judged by the same FaultEvaluator as the keuring
 * page, so the assistant never works a fault out on its own.
 */
class ReadFaultsTool implements Tool
{
    public static function name(): string
    {
        return 'maximum_faults';
    }

    public function description(): string
    {
        return 'Leest de maximale afwijkingen van keurpunten. Zonder argumenten: de afwijkingensets en welke '
            . 'uitkomsten een afwijking tegenhoudt. Met fault_set_id: per keurpunt, groep en vergelijking de regels. '
            . 'Met service_job_id: per meting van een keuring de toegestane marge en of hij erbinnen valt. Roep dit aan '
            . 'als iemand vraagt waarom een keuring niet goedgekeurd kan worden of welke afwijking ergens geldt.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'fault_set_id' => ['type' => 'integer', 'description' => 'Eén afwijkingenset helemaal lezen.'],
                'service_job_id' => ['type' => 'integer', 'description' => 'De metingen van één keuring beoordelen.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function authorize(User $user, array $arguments): bool
    {
        $job = isset($arguments['service_job_id']) ? ServiceJob::find((int) $arguments['service_job_id']) : null;

        return $job ? $user->can('view', $job) : $user->can('viewAny', FaultSet::class);
    }

    public function requiresConfirmation(): bool
    {
        return false;
    }

    public static function difficulty(): int
    {
        return 3;
    }

    public static function availableTo(): array
    {
        return ToolProfile::all();
    }

    public function execute(ToolCall $call): ToolResult
    {
        $job_id = $call->integerArgument('service_job_id');

        if ($job_id !== null) {
            $job = ServiceJob::with('childJobs')->find($job_id);

            return $job === null ? ToolResult::notFound('Keuring #' . $job_id) : $this->keuring($job);
        }

        $set_id = $call->integerArgument('fault_set_id');

        if ($set_id !== null) {
            $set = FaultSet::with(['productTypes', 'products.brand'])->find($set_id);

            return $set === null ? ToolResult::notFound('Afwijkingenset #' . $set_id) : $this->set($set);
        }

        $sets = FaultSet::with(['productTypes', 'products.brand'])->orderBy('name')->get();

        return ToolResult::ok([
            'tegengehouden_uitkomsten' => FaultBlocking::blockedValues(),
            'sets' => $sets->map(fn (FaultSet $set) => [
                'fault_set_id' => $set->id,
                'naam' => $set->name,
                'productsoorten' => $set->productTypes->pluck('name')->all(),
                'producten' => $set->products->pluck('display_name')->all(),
                'keurpunten' => $set->numericChecksQuery()->count(),
                'link' => '/faultsets/' . $set->id,
            ])->all(),
        ], count($sets) . ' afwijkingenset(s) gelezen.');
    }

    private function set(FaultSet $set): ToolResult
    {
        $config = FaultConfig::forSet($set);
        $judged = app(FaultEvaluator::class)->evaluate($config, []);

        return ToolResult::ok([
            'werking' => 'Een keurpunt in een groep krijgt de afwijking van de groep; zijn eigen regels wachten tot '
                . 'hij weer los staat. Een percentage is van de nominale waarde. Een vergelijking begrenst het '
                . 'verschil tussen de afwijkingen van twee keurpunten, of van de keurpunten met dezelfde nominale '
                . 'waarde in twee groepen. Staat een product zelf in een set, dan geldt die voor dat product en '
                . 'niet de set van zijn producttype.',
            'naam' => $set->name,
            'link' => '/faultsets/' . $set->id,
            'productsoorten' => $set->productTypes->pluck('name')->all(),
            'producten' => $set->products->pluck('display_name')->all(),
            'tegengehouden_uitkomsten' => FaultBlocking::blockedValues(),
            'keurpunten' => array_values(array_map(fn (array $check) => array_filter([
                'keurpunt' => $check['label'],
                'afwijking' => $check['tolerance'] === null ? 'geen' : FaultWords::rules($this->setFor($config, $check), $check['unit']),
                'geldt_van' => $check['group']['name'] ?? null,
                'marge' => FaultWords::range($check),
                'eigen_regels_wachten' => $check['has_dormant_own'] ?: null,
            ], fn ($value) => $value !== null), $judged['checks'])),
            'groepen' => array_values(array_map(fn (array $group) => [
                'naam' => $group['name'],
                'afwijking' => FaultWords::rules($group['set'], collect($config->checks)->firstWhere('group', $group['key'])['unit'] ?? null),
                'keurpunten' => collect($config->checks)->where('group', $group['key'])->pluck('label')->values()->all(),
            ], $config->groups)),
            'vergelijkingen' => array_map(fn (array $comparison) => $this->comparison($comparison), $judged['comparisons']),
        ], 'Afwijkingenset ' . $set->name . ' gelezen.');
    }

    private function keuring(ServiceJob $job): ToolResult
    {
        $faults = app(ServiceJobFaults::class);
        $jobs = collect([$job])->concat($job->childJobs);
        $judged = $jobs->map(fn (ServiceJob $one) => [$one, $faults->evaluate($one)]);
        $count = $judged->sum(fn ($pair) => $pair[1]['fault_count']);

        return ToolResult::ok([
            'link' => '/servicejobs/' . $job->id,
            'metingen_buiten_de_afwijking' => $count,
            'tegengehouden_uitkomsten' => $count > 0 ? FaultBlocking::blockedValues() : [],
            'keuringen' => $judged->map(fn ($pair) => [
                'service_job_id' => $pair[0]->id,
                'machine' => $pair[0]->historyLabel(),
                'afwijkingenset' => $faults->setFor($pair[0]->asset?->product)?->name,
                'metingen' => array_values(array_map(fn (array $check) => array_filter([
                    'keurpunt' => $check['label'],
                    'gemeten' => FaultWords::amount($check['reading'], $check['unit']),
                    'marge' => FaultWords::range($check),
                    'oordeel' => FaultWords::STATUS[$check['status']],
                ], fn ($value) => $value !== null), $pair[1]['checks'])),
                'vergelijkingen' => array_map(fn (array $comparison) => $this->comparison($comparison), $pair[1]['comparisons']),
            ])->all(),
        ], 'Keuring #' . $job->id . ': ' . $count . ' meting(en) buiten de afwijking.');
    }

    private function setFor(FaultConfig $config, array $check): array
    {
        return $check['group'] !== null
            ? $config->groups[$check['group']['key']]['set']
            : $config->checks[$check['service_check_id']]['own'];
    }

    private function comparison(array $comparison): array
    {
        return array_filter([
            'tussen' => $comparison['first_name'] . ' en ' . $comparison['second_name'],
            'oordeel' => FaultWords::STATUS[$comparison['status']],
            'paren' => array_map(fn (array $pair) => array_filter([
                'paar' => $pair['first_label'] . ' tegen ' . $pair['second_label'],
                'max_verschil' => FaultWords::amount($pair['max'], $pair['unit']),
                'verschil' => FaultWords::amount($pair['difference'], $pair['unit']),
                'oordeel' => FaultWords::STATUS[$pair['status']],
            ], fn ($value) => $value !== null), $comparison['pairs']),
            'zonder_partner' => $comparison['unpaired'] ?: null,
        ], fn ($value) => $value !== null);
    }
}

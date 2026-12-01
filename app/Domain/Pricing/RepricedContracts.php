<?php

namespace App\Domain\Pricing;

use App\Models\MaintenanceContract;
use App\Models\User;
use App\Support\Money;

/**
 * What changing models in the catalogue did to the contracts priced by them.
 *
 * A running contract on a price formula follows the models of its machines
 * (RecalculateContractPrice), so saving a model can reprice contracts on other
 * pages. Taken before the save and asked after it, this says on the screen of
 * the save which prices moved, from what to what: a price never changes in
 * silence, only the people who may see contract prices hear the amounts.
 */
final class RepricedContracts
{
    /** @param  array<int, string>  $prices  contract id => price before */
    private function __construct(private readonly array $prices, private readonly string $models) {}

    /** @param  array<int, int>  $product_ids */
    public static function before(array $product_ids): self
    {
        $prices = MaintenanceContract::query()
            ->whereNotNull('price_formula_version_id')
            ->notEnded()
            ->whereHas('assets', fn ($query) => $query->whereIn('product_id', $product_ids))
            ->pluck('price', 'id')
            ->map(fn ($price) => (string) $price)
            ->all();

        return new self($prices, count($product_ids) === 1 ? 'dit model' : 'deze modellen');
    }

    /** The sentence for the save's own message, starting with a space; empty when no price moved or this person may not see prices. */
    public function feedback(User $user): string
    {
        if ($this->prices === [] || !$user->can('seeFinancials', MaintenanceContract::class)) {
            return '';
        }

        $moved = MaintenanceContract::query()
            ->whereKey(array_keys($this->prices))
            ->get()
            ->reject(fn (MaintenanceContract $contract) => (string) $contract->price === $this->prices[$contract->id]);

        if ($moved->isEmpty()) {
            return '';
        }

        if ($moved->count() === 1) {
            $contract = $moved->first();

            return ' Contract ' . $contract->display_title . ' rekent met ' . $this->models . '; de prijs gaat van '
                . Money::euros($this->prices[$contract->id]) . ' naar ' . Money::euros($contract->price) . '.';
        }

        $before = $moved->sum(fn (MaintenanceContract $contract) => $contract->annualPrice((float) $this->prices[$contract->id]));
        $after = $moved->sum(fn (MaintenanceContract $contract) => $contract->annualPrice());

        return ' ' . $moved->count() . ' contracten rekenen met ' . $this->models . ' en hebben een nieuwe prijs: samen per jaar van '
            . Money::euros($before) . ' naar ' . Money::euros($after) . '.';
    }
}

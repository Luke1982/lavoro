<?php

namespace App\Http\Controllers;

use App\Actions\Pricing\LinkContractPriceFormulaAction;
use App\Http\Requests\MaintenanceContractPriceFormulaUpdateRequest;
use App\Models\MaintenanceContract;
use App\Models\PriceFormula;
use App\Models\PriceFormulaVersion;
use App\Support\Money;

class MaintenanceContractPriceFormulaController extends Controller
{
    /** Whoever changed the formula of a contract hears what the contract costs now. */
    public function update(
        MaintenanceContractPriceFormulaUpdateRequest $request,
        MaintenanceContract $maintenancecontract
    ) {
        $validated = $request->validated();
        $version = $maintenancecontract->priceFormulaVersion;

        if (array_key_exists('price_formula_id', $validated)) {
            $formula_id = $request->integer('price_formula_id') ?: null;
            $version = $this->chosenVersion($maintenancecontract, $formula_id, $request->boolean('to_latest'));
        }

        $price_before = $maintenancecontract->price;

        app(LinkContractPriceFormulaAction::class)->execute(
            $maintenancecontract,
            $version,
            array_key_exists('inputs', $validated) ? ($validated['inputs'] ?? []) : null,
        );

        $maintenancecontract->refresh();

        return redirect()->back()->with('success', $version === null
            ? $this->detachedMessage($price_before, $maintenancecontract->price)
            : $this->pricedMessage($maintenancecontract));
    }

    /** Taking the formula off puts back the contract's own price, if it had one before. */
    private function detachedMessage(string $price_before, string $price_after): string
    {
        return 'Prijsformule losgekoppeld. '
            . ($price_after === $price_before
                ? 'De prijs blijft ' . Money::euros($price_after)
                : 'De prijs gaat terug van ' . Money::euros($price_before) . ' naar ' . Money::euros($price_after)
                    . ', de eigen prijs van voor de formule')
            . '; voortaan vul je hem zelf in.';
    }

    private function pricedMessage(MaintenanceContract $contract): string
    {
        return 'De prijs is nu ' . Money::euros($contract->price) . ' per periode'
            . ($contract->one_time_price === null ? '' : ', plus ' . Money::euros($contract->one_time_price) . ' eenmalig')
            . '.';
    }

    /**
     * Another formula puts the contract on its newest version; the same one again
     * only moves it on when asked to, and nothing takes the formula off.
     */
    private function chosenVersion(
        MaintenanceContract $contract,
        ?int $formula_id,
        bool $to_latest
    ): ?PriceFormulaVersion {
        $formula = $formula_id === null ? null : PriceFormula::with('latestVersion')->find($formula_id);
        $current = $contract->priceFormulaVersion;

        if ($formula === null) {
            return null;
        }

        return $formula->id !== $current?->price_formula_id || $to_latest ? $formula->latestVersion : $current;
    }
}

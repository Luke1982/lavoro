<?php

namespace App\Listeners\Contracts;

use App\Actions\Contracts\RecalculateContractPriceAction;
use App\Domain\Signals\Contracts\ContractAssetAttached;
use App\Domain\Signals\Contracts\ContractAssetDetached;
use App\Domain\Signals\Contracts\ContractAssetDetachedByTransfer;
use App\Domain\Signals\Contracts\ContractAssetFrequencyChanged;
use App\Domain\Signals\Contracts\ContractFrequencyModeChanged;
use App\Domain\Signals\ModelChanged;
use App\Domain\Signals\Products\ProductAttributesChanged;
use App\Domain\Signals\Signals;
use App\Models\Asset;
use App\Models\MaintenanceContract;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * A contract with a price formula is priced by its machines, by their models and
 * by its own terms, so its price follows all three: a machine coming on or going
 * off, moving to another address or becoming another model; a model's prices,
 * brand, type or attributes changing, which the formula can price by; and the
 * contract's price interval, dates or maintenance frequency changing, which the
 * formula can count with. A contract without a formula keeps the price somebody
 * typed in, and one that has ended the price it ended with.
 */
class RecalculateContractPrice
{
    private const PRICED_MACHINE_FIELDS = ['product_id', 'location_id'];

    /** What PricedMachines reads off a machine's model. */
    private const PRICED_PRODUCT_FIELDS = ['retail_price', 'purchase_price', 'brand_id', 'product_type_id'];

    private const PRICED_CONTRACT_FIELDS = [
        'price_interval', 'price_interval_days', 'start_date', 'end_date', 'frequency', 'frequency_days',
        'auto_generate_interval', 'auto_generate_interval_days',
    ];

    public function __construct(private readonly RecalculateContractPriceAction $recalculate) {}

    public function handleAttached(ContractAssetAttached $signal): void
    {
        $this->recalculate->execute($signal->contract);
    }

    /** A contract being deleted has no price left to keep. */
    public function handleDetached(ContractAssetDetached $signal): void
    {
        if ($signal->contract_deleted) {
            return;
        }

        $this->recalculate->execute($signal->contract);
    }

    public function handleDetachedByTransfer(ContractAssetDetachedByTransfer $signal): void
    {
        $this->recalculate->execute($signal->contract);
    }

    public function handleFrequencyChanged(ContractAssetFrequencyChanged $signal): void
    {
        $this->recalculate->execute($signal->contract);
    }

    public function handleFrequencyModeChanged(ContractFrequencyModeChanged $signal): void
    {
        $this->recalculate->execute($signal->contract);
    }

    public function handleProductAttributesChanged(ProductAttributesChanged $signal): void
    {
        $this->recalculateContractsOf($signal->product);
    }

    /**
     * Read off the model rather than off the trail's list of changes: a field
     * another signal reports is left out of that list, and would stop repricing.
     */
    public function handleRecordChanged(ModelChanged $signal): void
    {
        $model = $signal->model;

        if ($model instanceof MaintenanceContract && $model->wasChanged(self::PRICED_CONTRACT_FIELDS)) {
            $this->recalculate->execute($model);
        } elseif ($model instanceof Asset && $model->wasChanged(self::PRICED_MACHINE_FIELDS)) {
            $contract_ids = DB::table('assetables')
                ->where('asset_id', $model->getKey())
                ->where('assetable_type', MaintenanceContract::class)
                ->pluck('assetable_id');

            MaintenanceContract::whereKey($contract_ids)
                ->whereNotNull('price_formula_version_id')
                ->get()
                ->each(fn (MaintenanceContract $contract) => $this->recalculate->execute($contract));
        } elseif ($model instanceof Product && $model->wasChanged(self::PRICED_PRODUCT_FIELDS)) {
            $this->recalculateContractsOf($model);
        }
    }

    /**
     * Every running contract on a formula with a machine of this model. One
     * model can be on hundreds of contracts, each repricing with an entry of its
     * own, so it runs as the batch it is rather than against a request's ceiling.
     */
    private function recalculateContractsOf(Product $product): void
    {
        Signals::asBatch(fn () => MaintenanceContract::query()
            ->whereNotNull('price_formula_version_id')
            ->notEnded()
            ->whereHas('assets', fn ($query) => $query->where('product_id', $product->getKey()))
            ->get()
            ->each(fn (MaintenanceContract $contract) => $this->recalculate->execute($contract)));
    }
}

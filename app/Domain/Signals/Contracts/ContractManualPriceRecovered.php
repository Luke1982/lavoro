<?php

namespace App\Domain\Signals\Contracts;

use App\Domain\Signals\BaseSignal;
use App\Models\MaintenanceContract;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * A contract put on a price formula before its own price was kept got that
 * price back from its timeline, so taking the formula off puts it back.
 */
class ContractManualPriceRecovered extends BaseSignal
{
    use ReportsContractPrices;

    public function __construct(
        public MaintenanceContract $contract,
        public int $price_cents,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'contract.manual_price_recovered';
    }

    public static function label(): string
    {
        return 'Eigen prijs teruggevonden';
    }

    public static function coveredFields(): array
    {
        return ['manual_price'];
    }

    public function requiredPermission(): ?string
    {
        return 'maintenancecontract.see_financials';
    }

    public function subject(): Model
    {
        return $this->contract;
    }

    public function activityDescription(): ?string
    {
        return 'Eigen prijs van voor de prijsformule teruggevonden in de geschiedenis: '
            . Money::euros($this->price_cents / 100) . '; die komt terug als de formule eraf gaat';
    }

    public function changes(): array
    {
        return [self::priceChange('manual_price', 'Bewaarde eigen prijs', null, $this->price_cents)];
    }
}

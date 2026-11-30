<?php

namespace App\Domain\Signals\Contracts;

use App\Domain\Signals\BaseSignal;
use App\Models\MaintenanceContract;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * A contract was put on a price formula, moved to another version of it, taken
 * off it, or had what is filled in for the formula's inputs changed. What that
 * does to the price is a fact of its own, ContractPriceRecalculated, so a change
 * that happens to leave the price as it was still shows up.
 *
 * Putting a formula on keeps the price the contract had, and taking it off puts
 * that price back. Both belong to this fact, not to a recalculation.
 */
class ContractPriceFormulaChanged extends BaseSignal
{
    use ReportsContractPrices;

    /**
     * @param  array<int, array{name: string, old: mixed, new: mixed, default: float}>  $input_changes
     * @param  ?int  $kept_price_cents  the contract's own price, kept while a formula prices it
     * @param  ?int  $replaced_price_cents  what the formula last gave, when its own price comes back
     * @param  ?int  $restored_price_cents  the contract's own price, back now the formula is off
     */
    public function __construct(
        public MaintenanceContract $contract,
        public ?string $previous_version,
        public ?string $new_version,
        public array $input_changes = [],
        public ?int $dropped_one_time_cents = null,
        public ?int $kept_price_cents = null,
        public ?int $replaced_price_cents = null,
        public ?int $restored_price_cents = null,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'contract.price_formula_changed';
    }

    public static function label(): string
    {
        return 'Prijsformule gewijzigd';
    }

    public static function coveredFields(): array
    {
        return ['price_formula_version_id', 'price_formula_inputs', 'one_time_price', 'manual_price'];
    }

    public function activityCategory(): string
    {
        return 'other';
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
        if ($this->previous_version === $this->new_version) {
            return 'Invoer voor de prijsformule gewijzigd';
        }

        if ($this->previous_version === null) {
            return 'Prijsformule gekoppeld: ' . $this->new_version
                . ($this->kept_price_cents === null
                    ? ''
                    : '; de eigen prijs van ' . Money::euros($this->kept_price_cents / 100)
                        . ' is bewaard en komt terug als de formule eraf gaat');
        }

        if ($this->new_version === null) {
            return 'Prijsformule losgekoppeld (was ' . $this->previous_version . '); '
                . ($this->restored_price_cents === null
                    ? 'de prijs wordt voortaan met de hand ingevuld'
                    : 'de prijs gaat terug naar ' . Money::euros($this->restored_price_cents / 100)
                        . ', de eigen prijs van voor de formule')
                . ($this->dropped_one_time_cents === null
                    ? ''
                    : '; de eenmalige kosten van ' . Money::euros($this->dropped_one_time_cents / 100) . ' vervallen');
        }

        return 'Prijsformule gewijzigd van ' . $this->previous_version . ' naar ' . $this->new_version;
    }

    public function changes(): array
    {
        $changes = [];

        if ($this->previous_version !== $this->new_version) {
            $changes[] = [
                'field' => 'price_formula_version_id',
                'label' => 'Prijsformule',
                'old_value' => $this->previous_version,
                'new_value' => $this->new_version,
                'old_label' => $this->previous_version,
                'new_label' => $this->new_version,
            ];
        }

        if ($this->kept_price_cents !== null) {
            $changes[] = self::priceChange('manual_price', 'Bewaarde eigen prijs', null, $this->kept_price_cents);
        }

        if ($this->restored_price_cents !== null && $this->restored_price_cents !== $this->replaced_price_cents) {
            $changes[] = self::priceChange('price', 'Prijs', $this->replaced_price_cents, $this->restored_price_cents);
        }

        if ($this->dropped_one_time_cents !== null) {
            $changes[] = self::priceChange('one_time_price', 'Eenmalige kosten', $this->dropped_one_time_cents, null);
        }

        foreach ($this->input_changes as $change) {
            $old = $this->shown($change['old'], $change['default']);
            $new = $this->shown($change['new'], $change['default']);
            $changes[] = [
                'field' => 'price_formula_inputs',
                'label' => $change['name'],
                'old_value' => $old,
                'new_value' => $new,
                'old_label' => $old,
                'new_label' => $new,
            ];
        }

        return $changes;
    }

    private function shown(mixed $value, float $default): string
    {
        $number = $value === null ? $default : (float) $value;
        $text = rtrim(rtrim(number_format($number, 2, ',', '.'), '0'), ',');

        return $value === null ? $text . ' (standaard)' : $text;
    }
}

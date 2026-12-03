<?php

namespace App\Domain\Signals\Faults;

use App\Domain\Signals\BaseSignal;
use App\Models\FaultSet;
use Illuminate\Database\Eloquent\Model;

/**
 * The maximum faults of a fault set changed: it was made, its canvas was
 * saved, product types or products were added to it or taken off it, or it was
 * removed. The open keuringen of those product types and products are judged
 * again (RecountOpenServiceJobFaults); finished ones keep the count they were
 * closed with.
 */
class FaultSetChanged extends BaseSignal
{
    /**
     * @param  array<int, int>  $product_type_ids  every product type whose faults this changed, also one just taken off
     * @param  array<int, int>  $product_ids  every single product whose faults this changed, also one just taken off
     */
    public function __construct(
        public FaultSet $fault_set,
        public array $product_type_ids = [],
        public array $product_ids = [],
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'faultset.changed';
    }

    public static function label(): string
    {
        return 'Maximale afwijkingen gewijzigd';
    }

    public function activityCategory(): string
    {
        return 'updated';
    }

    public function subject(): Model
    {
        return $this->fault_set;
    }

    /**
     * Keurpunten and their faults are admin setup without a timeline, like the
     * keurpunten themselves: nothing would show the entry, so none is written.
     * The signal is there for what follows from it.
     */
    public function activityDescription(): ?string
    {
        return null;
    }
}

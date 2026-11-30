<?php

use App\Domain\Signals\Contracts\ContractManualPriceRecovered;
use App\Domain\Signals\Contracts\ContractPriceFormulaChanged;
use App\Domain\Signals\Contracts\ContractPriceRecalculated;
use App\Domain\Signals\Signals;
use App\Models\MaintenanceContract;
use App\Support\Money;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The price a contract had before a price formula took it over, so taking the
 * formula off puts that price back instead of leaving the formula's.
 *
 * Contracts already on a formula find it on their timeline: linking the formula
 * repriced the contract at once, so the entry right after the link holds the
 * price from before. Each price found gets an entry of its own. A contract made
 * from a template with a formula started at nothing and has nothing to find.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_contracts', function (Blueprint $table) {
            $table->decimal('manual_price', 10, 2)->nullable()->after('price_formula_inputs');
        });

        MaintenanceContract::whereNotNull('price_formula_version_id')->each(function (MaintenanceContract $contract) {
            $price_cents = $this->priceBeforeFormula($contract);

            if ($price_cents > 0) {
                DB::table('maintenance_contracts')
                    ->where('id', $contract->id)
                    ->update(['manual_price' => $price_cents / 100]);
                Signals::dispatch(new ContractManualPriceRecovered($contract, $price_cents));
            }
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_contracts', function (Blueprint $table) {
            $table->dropColumn('manual_price');
        });
    }

    private function priceBeforeFormula(MaintenanceContract $contract): ?int
    {
        $timeline = fn () => DB::table('activities')
            ->where('activities.subject_type', $contract->getMorphClass())
            ->where('activities.subject_id', $contract->id);

        $linked_id = $timeline()
            ->join('activity_changes', 'activity_changes.activity_id', '=', 'activities.id')
            ->where('activities.event_key', ContractPriceFormulaChanged::key())
            ->where('activity_changes.field', 'price_formula_version_id')
            ->whereNull('activity_changes.old_value')
            ->max('activities.id');

        $repriced = $linked_id === null ? null : $timeline()->where('id', '>', $linked_id)->orderBy('id')->first();

        if ($repriced?->event_key !== ContractPriceRecalculated::key()) {
            return null;
        }

        return Money::cents(DB::table('activity_changes')
            ->where('activity_id', $repriced->id)
            ->where('field', 'price')
            ->value('old_value'));
    }
};

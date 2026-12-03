<?php

use App\Models\FaultSet;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Single products with a fault set of their own, ahead of the set of their
     * product type. A product is in one set at most, so a keuring always knows
     * which faults it is judged by.
     */
    public function up(): void
    {
        Schema::create('faultsetables', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(FaultSet::class)->constrained()->cascadeOnDelete();
            $table->morphs('faultsetable');
            $table->timestamps();

            $table->unique(['faultsetable_type', 'faultsetable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faultsetables');
    }
};

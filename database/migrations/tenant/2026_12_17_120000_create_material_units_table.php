<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A material is counted in its own usage unit, and may be booked in others: a
 * box of 12, a roll of 50 metres. Each other unit says how many of the material's
 * own unit it holds, and may have a sale price of its own; without one it costs
 * that many times the material's price. Stock stays counted in the material's own
 * unit. A unit that does not say what it holds takes nothing from stock, and has
 * a sale price of its own.
 *
 * A booked line keeps the unit it was booked in and how many of the own unit
 * that was at the time (none for a unit without contents), so the stock it gives
 * back stays right when the unit is changed later. A quote line and a product's standard or installation material
 * keep the unit too, so what they book later is counted the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->cascadeOnDelete();
            $table->foreignId('material_usage_unit_id')->constrained();
            $table->decimal('factor', 12, 4)->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->timestamps();

            $table->unique(['material_id', 'material_usage_unit_id']);
        });

        Schema::table('materiables', function (Blueprint $table) {
            $table->foreignId('material_unit_id')->nullable()->after('material_id')->constrained()->nullOnDelete();
            $table->decimal('unit_factor', 12, 4)->default(1)->after('quantity');
        });

        Schema::table('quote_lines', function (Blueprint $table) {
            $table->foreignId('material_unit_id')->nullable()->after('unit')->constrained()->nullOnDelete();
        });

        Schema::table('productables', function (Blueprint $table) {
            $table->foreignId('material_unit_id')->nullable()->after('quantity')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['productables', 'quote_lines', 'materiables'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('material_unit_id'));
        }

        Schema::table('materiables', fn (Blueprint $table) => $table->dropColumn('unit_factor'));

        Schema::dropIfExists('material_units');
    }
};

<?php

use App\Models\Material;
use App\Models\Vehicle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Materials in a vehicle: per vehicle and material how many lie in it, beside
 * the warehouse count on the material itself. A material line on a werkbon
 * keeps how much of it came out of which vehicle, so changing or removing the
 * line puts it back where it came from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Vehicle::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Material::class)->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 10, 2)->default(0);
            $table->timestamps();
            $table->unique(['vehicle_id', 'material_id']);
        });

        Schema::table('materiables', function (Blueprint $table) {
            $table->foreignIdFor(Vehicle::class)->nullable()->after('material_id')->constrained()->nullOnDelete();
            $table->decimal('from_vehicle', 10, 2)->default(0)->after('vehicle_id');
        });
    }

    public function down(): void
    {
        Schema::table('materiables', function (Blueprint $table) {
            $table->dropConstrainedForeignIdFor(Vehicle::class);
            $table->dropColumn('from_vehicle');
        });

        Schema::dropIfExists('vehicle_stocks');
    }
};

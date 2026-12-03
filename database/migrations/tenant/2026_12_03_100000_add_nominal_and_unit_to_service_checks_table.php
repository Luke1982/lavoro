<?php

use App\Models\MeasurementUnit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a numeric keurpunt measures against: the value it should read and the
     * unit it reads in, picked from one list, so that two keurpunten in bar are
     * in the same unit and can be compared. A percentage fault is a percentage
     * of the nominal value, so a keurpunt without one cannot have a maximum fault.
     */
    public function up(): void
    {
        Schema::create('measurement_units', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20)->unique();
            $table->string('name', 100)->nullable();
            $table->timestamps();
        });

        Schema::table('service_checks', function (Blueprint $table) {
            $table->decimal('nominal', 16, 4)->nullable()->after('type');
            $table->foreignIdFor(MeasurementUnit::class)->nullable()->after('nominal')->constrained()->restrictOnDelete();
        });

        $now = now();
        DB::table('measurement_units')->insert(array_map(fn (array $unit) => [
            'symbol' => $unit[0],
            'name' => $unit[1],
            'created_at' => $now,
            'updated_at' => $now,
        ], [
            ['bar', 'Druk'],
            ['°C', 'Temperatuur'],
            ['A', 'Stroom'],
            ['V', 'Spanning'],
            ['kW', 'Vermogen'],
            ['kg', 'Gewicht'],
            ['N', 'Kracht'],
            ['m³/h', 'Debiet'],
            ['ppm', 'Concentratie'],
            ['%', 'Percentage'],
        ]));
    }

    public function down(): void
    {
        Schema::table('service_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignIdFor(MeasurementUnit::class);
            $table->dropColumn('nominal');
        });

        Schema::dropIfExists('measurement_units');
    }
};

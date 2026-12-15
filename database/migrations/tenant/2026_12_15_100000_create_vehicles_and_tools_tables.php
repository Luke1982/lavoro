<?php

use App\Models\Supplier;
use App\Models\Vehicle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company's own vehicles and tools. Who drives a vehicle is a userables row
 * of type 'driver', and its APK date comes from the RDW or is typed in; a tool
 * lies in at most one vehicle. A tool's code is what
 * its QR code carries, so it is unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('license_plate', 20)->nullable()->unique();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->date('apk_expires_on')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('model')->nullable();
            $table->string('code', 100)->unique();
            $table->foreignIdFor(Supplier::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Vehicle::class)->nullable()->constrained()->nullOnDelete();
            $table->date('next_service_date')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tools');
        Schema::dropIfExists('vehicles');
    }
};

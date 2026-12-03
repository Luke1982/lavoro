<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many readings of a keuring fall outside their maximum fault, counting a
     * failed comparison as one. Kept on the keuring so Periodieke controles can
     * filter on it; worked out again whenever a reading changes, and for every
     * open keuring of a product type when its faults are saved.
     */
    public function up(): void
    {
        Schema::table('service_jobs', function (Blueprint $table) {
            $table->unsignedInteger('fault_count')->default(0)->after('outcome');
            $table->index('fault_count');
        });
    }

    public function down(): void
    {
        Schema::table('service_jobs', function (Blueprint $table) {
            $table->dropIndex(['fault_count']);
            $table->dropColumn('fault_count');
        });
    }
};

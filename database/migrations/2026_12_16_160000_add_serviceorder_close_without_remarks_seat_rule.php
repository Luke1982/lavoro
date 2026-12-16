<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Werkbonnen are closed on site, so a field seat may carry the right to close one
 * without remarks as well as an office seat.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        DB::connection('central')->table('seat_permission_rules')->insertOrIgnore([
            'name' => 'serviceorder.close_without_remarks',
            'label' => 'Mag werkbonnen sluiten zonder opmerkingen',
            'field_allowed' => true,
            'office_allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection('central')->table('seat_permission_rules')->where('name', 'serviceorder.close_without_remarks')->delete();
    }
};

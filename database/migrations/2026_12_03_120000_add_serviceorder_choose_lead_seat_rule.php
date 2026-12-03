<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Choosing who carries a werkbon is the planner's work, so a field seat does not
 * carry it until the landlord panel says otherwise.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        DB::connection('central')->table('seat_permission_rules')->insertOrIgnore([
            'name' => 'serviceorder.choose_lead',
            'label' => 'Hoofdverantwoordelijke van een werkbon zien en kiezen',
            'field_allowed' => false,
            'office_allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection('central')->table('seat_permission_rules')->where('name', 'serviceorder.choose_lead')->delete();
    }
};

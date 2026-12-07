<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The RME link with the RDW: keuringsresultaten of meetmiddelen reported for the
 * customer, once a day. A module because most customers do not keur meetmiddelen
 * for APK garages at all; its tables only exist for whoever has it (ModuleSchemas).
 *
 * Its two rights are office work: what goes to the RDW and with which certificate.
 */
return new class extends Migration
{
    protected $connection = 'central';

    private array $rules = [
        ['rme.read', 'RME-meldingen bekijken', false],
        ['rme.manage', 'RME-koppeling beheren', false],
    ];

    public function up(): void
    {
        DB::connection('central')->table('modules')->insertOrIgnore([
            'key' => 'rme',
            'name' => 'RME-koppeling (RDW)',
            'price_cents' => 0,
            'sort_order' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($this->rules as [$name, $label, $field_allowed]) {
            DB::connection('central')->table('seat_permission_rules')->insertOrIgnore([
                'name' => $name,
                'label' => $label,
                'field_allowed' => $field_allowed,
                'office_allowed' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::connection('central')->table('seat_permission_rules')
            ->whereIn('name', array_column($this->rules, 0))
            ->delete();

        DB::connection('central')->table('modules')->where('key', 'rme')->delete();
    }
};

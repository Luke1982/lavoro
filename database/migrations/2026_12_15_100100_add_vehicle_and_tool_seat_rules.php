<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A mechanic looks up which van to take and scans the tool in their hand;
 * keeping the fleet and the tool list is office work.
 */
return new class extends Migration
{
    protected $connection = 'central';

    private array $rules = [
        ['vehicle.read', 'Voertuigen bekijken', true],
        ['vehicle.create', 'Voertuigen aanmaken', false],
        ['vehicle.update', 'Voertuigen wijzigen', false],
        ['vehicle.delete', 'Voertuigen verwijderen', false],
        ['tool.read', 'Gereedschap bekijken', true],
        ['tool.create', 'Gereedschap aanmaken', false],
        ['tool.update', 'Gereedschap wijzigen', false],
        ['tool.delete', 'Gereedschap verwijderen', false],
    ];

    public function up(): void
    {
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
    }
};

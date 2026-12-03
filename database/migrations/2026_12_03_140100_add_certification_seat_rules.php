<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seeing which certifications exist and who holds them is harmless on the road;
 * keeping that list and handing them out is office work.
 */
return new class extends Migration
{
    protected $connection = 'central';

    private array $rules = [
        ['certification.read', 'Certificeringen bekijken', true],
        ['certification.create', 'Certificeringen aanmaken', false],
        ['certification.update', 'Certificeringen wijzigen', false],
        ['certification.delete', 'Certificeringen verwijderen', false],
        ['certification.assign', 'Certificeringen aan gebruikers toekennen', false],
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

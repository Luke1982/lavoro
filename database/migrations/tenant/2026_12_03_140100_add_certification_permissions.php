<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private array $permissions = [
        ['name' => 'certification.read', 'label' => 'Certificeringen bekijken'],
        ['name' => 'certification.create', 'label' => 'Certificeringen aanmaken'],
        ['name' => 'certification.update', 'label' => 'Certificeringen wijzigen'],
        ['name' => 'certification.delete', 'label' => 'Certificeringen verwijderen'],
        ['name' => 'certification.assign', 'label' => 'Certificeringen aan gebruikers toekennen'],
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) {
            if (!Permission::where('name', $permission['name'])->exists()) {
                Permission::create($permission);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->permissions as $permission) {
            Permission::where('name', $permission['name'])->delete();
        }
    }
};

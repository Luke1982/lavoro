<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    private array $permissions = [
        ['name' => 'vehicle.read', 'label' => 'Voertuigen bekijken'],
        ['name' => 'vehicle.create', 'label' => 'Voertuigen aanmaken'],
        ['name' => 'vehicle.update', 'label' => 'Voertuigen wijzigen'],
        ['name' => 'vehicle.delete', 'label' => 'Voertuigen verwijderen'],
        ['name' => 'tool.read', 'label' => 'Gereedschap bekijken'],
        ['name' => 'tool.create', 'label' => 'Gereedschap aanmaken'],
        ['name' => 'tool.update', 'label' => 'Gereedschap wijzigen'],
        ['name' => 'tool.delete', 'label' => 'Gereedschap verwijderen'],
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

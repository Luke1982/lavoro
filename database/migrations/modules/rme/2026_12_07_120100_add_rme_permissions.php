<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

/**
 * Only for a customer with the module, so the role screen of anyone else does not
 * offer rights to something they do not have.
 */
return new class extends Migration
{
    private array $permissions = [
        ['name' => 'rme.read', 'label' => 'RME-meldingen bekijken'],
        ['name' => 'rme.manage', 'label' => 'RME-koppeling beheren'],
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

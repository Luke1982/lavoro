<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

/**
 * Who may see which monteur carries a werkbon and choose them: the widget on the
 * werkbon and the mark on the appointment in the planner both hang on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Permission::where('name', 'serviceorder.choose_lead')->exists()) {
            Permission::create([
                'name' => 'serviceorder.choose_lead',
                'label' => 'Hoofdverantwoordelijke van een werkbon zien en kiezen',
            ]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'serviceorder.choose_lead')->delete();
    }
};

<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

/**
 * Who may close a werkbon without the photos the administrator asks for: the
 * photo minimums do not hold them back; the remarks, tasks and signature still do.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Permission::where('name', 'serviceorder.close_without_photos')->exists()) {
            Permission::create([
                'name' => 'serviceorder.close_without_photos',
                'label' => "Mag werkbonnen sluiten zonder foto's",
            ]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'serviceorder.close_without_photos')->delete();
    }
};

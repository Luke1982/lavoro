<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

/**
 * Who may close a werkbon without the remarks the administrator asks for: the
 * remark minimums, their length included, do not hold them back; the photos,
 * tasks and signature still do.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Permission::where('name', 'serviceorder.close_without_remarks')->exists()) {
            Permission::create([
                'name' => 'serviceorder.close_without_remarks',
                'label' => 'Mag werkbonnen sluiten zonder opmerkingen',
            ]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'serviceorder.close_without_remarks')->delete();
    }
};

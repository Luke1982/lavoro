<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;

/**
 * Who may close a werkbon the customer has not signed: the signature does not
 * hold them back; the photos, remarks and tasks still do.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Permission::where('name', 'serviceorder.close_without_signature')->exists()) {
            Permission::create([
                'name' => 'serviceorder.close_without_signature',
                'label' => 'Mag werkbonnen sluiten zonder handtekening',
            ]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'serviceorder.close_without_signature')->delete();
    }
};

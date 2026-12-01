<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Remarks and photos on a werkbon were either tabbed or not; now there is a
 * third way, one list of remarks, so the yes or no becomes the layout's name.
 * A customer who never chose keeps the default, separate boxes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tabbed = DB::table('general_settings')->where('key', 'serviceorder_tabbed_remarks_photos')->value('value');

        if ($tabbed !== null) {
            DB::table('general_settings')->updateOrInsert(
                ['key' => 'serviceorder_remarks_photos_layout'],
                ['value' => $tabbed === '1' ? 'tabbed' : 'separate', 'created_at' => now(), 'updated_at' => now()],
            );
        }

        DB::table('general_settings')->where('key', 'serviceorder_tabbed_remarks_photos')->delete();
    }

    public function down(): void
    {
        $layout = DB::table('general_settings')->where('key', 'serviceorder_remarks_photos_layout')->value('value');

        if ($layout !== null) {
            DB::table('general_settings')->updateOrInsert(
                ['key' => 'serviceorder_tabbed_remarks_photos'],
                ['value' => $layout === 'separate' ? '0' : '1', 'created_at' => now(), 'updated_at' => now()],
            );
        }

        DB::table('general_settings')->where('key', 'serviceorder_remarks_photos_layout')->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Photos are no longer taken in the times window, so the minimum per monteur
 * per appointment becomes a minimum per werkbon per planned day, holding back
 * everyone on it. A company that asked for photos keeps asking for as many;
 * switching them off had already stored that minimum as zero. One that set
 * the new minimum already keeps it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $minimum = (int) DB::table('general_settings')->where('key', 'event_min_photos_per_user')->value('value');

        if ($minimum > 0) {
            DB::table('general_settings')->insertOrIgnore([
                ['key' => 'serviceorder_daily_photos_minimum', 'value' => (string) $minimum, 'created_at' => now(), 'updated_at' => now()],
                ['key' => 'serviceorder_daily_photos_enforcement', 'value' => 'everyone', 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        DB::table('general_settings')->whereIn('key', ['event_photos_enabled', 'event_min_photos_per_user'])->delete();
    }
};

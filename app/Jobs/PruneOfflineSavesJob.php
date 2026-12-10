<?php

namespace App\Jobs;

use App\Http\Middleware\ReplaysOfflineSaves;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Forgets the ids of saves sent from phones (ReplaysOfflineSaves). A phone sends
 * one again only when the answer to an earlier attempt never reached it, and it
 * does so as soon as it has a connection; a month covers a phone that stayed
 * off the network for weeks. An attempt that never finished is long given up.
 */
class PruneOfflineSavesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const KEEP_DAYS = 30;

    public function handle(): void
    {
        DB::table('offline_saves')->where('finished_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

        DB::table('offline_saves')
            ->whereNull('finished_at')
            ->where('updated_at', '<', now()->subMinutes(ReplaysOfflineSaves::ABANDONED_AFTER_MINUTES))
            ->delete();
    }
}

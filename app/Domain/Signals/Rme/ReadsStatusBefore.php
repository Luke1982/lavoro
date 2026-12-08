<?php

namespace App\Domain\Signals\Rme;

use Illuminate\Database\Eloquent\Model;

/**
 * The status a record had before its last save, for a signal raised right after it.
 * Nothing before when that save created it; the same status when the save changed
 * something else. A record created and then saved again in the same request still
 * says wasRecentlyCreated, so that flag alone would call every later step its birth.
 */
trait ReadsStatusBefore
{
    private static function statusBefore(Model $record): ?string
    {
        $changes = $record->getChanges();

        return match (true) {
            array_key_exists('status', $changes) => $record->getPrevious()['status'] ?? null,
            $record->wasRecentlyCreated && $changes === [] => null,
            default => $record->status,
        };
    }
}

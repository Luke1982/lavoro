<?php

namespace App\Models\Rme;

use App\Domain\Rme\Data\Report;
use App\Domain\Rme\RmeProcess;
use App\Models\Contracts\LinkedFromNotifications;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An answer from RME, kept as the daily exchange fetched it. $summary is what it
 * came down to, in a sentence.
 *
 * $outcomes is what RME said per meetmiddel, as read when it came in, so the page
 * can show it as a sheet without knowing how the answer was formatted.
 *
 * @property string $kind processing, rejection or unreadable
 * @property array<int, array{brand: string, type: string, serial_number: string, accepted: bool, message: ?string}>|null $outcomes
 */
class RmeReport extends Model implements LinkedFromNotifications
{
    protected $fillable = [
        'rme_batch_id', 'kind', 'remote_name', 'process', 'reference', 'contents', 'outcomes', 'summary', 'acknowledged_at',
    ];

    protected $hidden = ['contents'];

    protected $casts = [
        'process' => RmeProcess::class,
        'acknowledged_at' => 'datetime',
        'outcomes' => 'array',
    ];

    public function notificationPath(): string
    {
        return '/rme?report=' . $this->id;
    }

    public function hasErrors(): bool
    {
        return $this->kind !== Report::PROCESSING
            || $this->rme_batch_id === null
            || collect($this->outcomes ?? [])->contains('accepted', false);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(RmeBatch::class, 'rme_batch_id');
    }
}

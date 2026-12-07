<?php

namespace App\Models\Rme;

use App\Domain\Rme\RmeProcess;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One file for RME: one process, the keuringen in it, the bytes as they were sent.
 *
 * ready      made by hand on request, waiting for someone to send it in WEBREB
 * sent       at RME, waiting for its report
 * processed  RME reported on every keuring in it
 * rejected   RME refused the file as a whole
 *
 * @property RmeProcess $process
 * @property string $status
 */
class RmeBatch extends Model
{
    public const READY = 'ready';

    public const SENT = 'sent';

    public const PROCESSED = 'processed';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'process', 'gateway', 'environment', 'reference', 'filename', 'contents', 'record_count',
        'status', 'sent_at', 'sent_by', 'error',
    ];

    protected $hidden = ['contents'];

    protected $casts = [
        'process' => RmeProcess::class,
        'sent_at' => 'datetime',
    ];

    public function submissions(): HasMany
    {
        return $this->hasMany(RmeSubmission::class, 'rme_batch_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(RmeReport::class, 'rme_batch_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}

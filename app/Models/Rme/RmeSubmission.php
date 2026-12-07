<?php

namespace App\Models\Rme;

use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Rme\RmeProcess;
use App\Models\Asset;
use App\Models\ServiceJob;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One keuring on its way to RME, from the moment it was finished to RME's answer.
 *
 * pending   waiting for the next file
 * held      cannot go yet; held_reason says what is missing
 * sent      in a file, waiting for RME's report
 * accepted  RME took it in
 * rejected  RME refused it; result_message says why
 *
 * Which process it goes by is decided when the file is made, not when the keuring
 * is finished: a machine registered in yesterday's file only gets results today.
 * $record is what went, as it went.
 *
 * @property RmeProcess|null $process
 * @property string $status
 * @property array<string, string|null>|null $record
 */
class RmeSubmission extends Model
{
    public const PENDING = 'pending';

    public const HELD = 'held';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const LABELS = [
        self::PENDING => 'In de wachtrij',
        self::HELD => 'Tegengehouden',
        self::SENT => 'Bij RME',
        self::ACCEPTED => 'Verwerkt door RME',
        self::REJECTED => 'Geweigerd door RME',
    ];

    /** Still to go: what the next file picks up. */
    public const WAITING = [self::PENDING, self::HELD];

    protected $fillable = [
        'service_job_id', 'asset_id', 'process', 'status', 'held_reason', 'rme_batch_id', 'record',
        'result_message', 'inspected_on', 'due_on', 'resolved_at',
    ];

    protected $casts = [
        'process' => RmeProcess::class,
        'record' => 'array',
        'inspected_on' => 'date',
        'due_on' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereIn('status', self::WAITING);
    }

    public function sentRecord(): ?RmeRecord
    {
        return $this->record ? RmeRecord::fromArray($this->record) : null;
    }
}

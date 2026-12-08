<?php

namespace App\Models\Rme;

use App\Domain\Assistant\Reading\Concept;
use App\Domain\Rme\Data\RmeRecord;
use App\Domain\Rme\RmeProcess;
use App\Models\Asset;
use App\Models\ServiceJob;
use App\Models\Traits\HasActivities;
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
#[Concept(
    what: 'Een afgeronde keuring van een meetmiddel, op weg naar het register meetmiddelen (RME) van de RDW, dat de keuring uiterlijk tien werkdagen na de keuringsdatum moet hebben. De status: pending staat in de wachtrij voor het volgende bestand, held is tegengehouden omdat er iets ontbreekt (de reden staat erbij), sent is bij RME en wacht op het verslag, accepted is verwerkt door RME, rejected is geweigerd door RME (het antwoord staat erbij) en moet worden verbeterd en opnieuw aangeboden.',
    recognised_by: 'De machine met merk, type en serienummer, de klant en de keuringsdatum.',
)]
class RmeSubmission extends Model
{
    use HasActivities;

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

    /** The names the assistant reads these columns by; its history is told by the RmeSubmission signals. */
    protected array $activity_labels = [
        'status' => 'Status (RME)',
        'process' => 'Proces',
        'held_reason' => 'Reden tegengehouden',
        'result_message' => 'Antwoord van RME',
        'inspected_on' => 'Gekeurd op',
        'due_on' => 'Uiterlijk bij RME',
        'resolved_at' => 'Antwoord ontvangen',
        'asset_id' => 'Machine',
        'service_job_id' => 'Keuring',
        'rme_batch_id' => 'Bestand',
        'record' => 'Wat er verstuurd is',
    ];

    protected array $activity_relations = [
        'asset_id' => ['asset', 'serial_number'],
        'rme_batch_id' => ['batch', 'filename'],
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

    public function batch(): BelongsTo
    {
        return $this->belongsTo(RmeBatch::class, 'rme_batch_id');
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereIn('status', self::WAITING);
    }

    /** How the assistant and the timelines name it: by its machine and the day of the keuring. */
    public function historyLabel(): string
    {
        return 'RME-melding van ' . ($this->asset?->historyLabel() ?? 'een verwijderde machine')
            . ($this->inspected_on ? ', gekeurd op ' . $this->inspected_on->format('d-m-Y') : '');
    }

    public function sentRecord(): ?RmeRecord
    {
        return $this->record ? RmeRecord::fromArray($this->record) : null;
    }
}

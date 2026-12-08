<?php

namespace App\Models\Rme;

use App\Domain\Assistant\Reading\Concept;
use App\Domain\Rme\RmeProcess;
use App\Models\Traits\HasActivities;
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
#[Concept(
    what: 'Een bestand met keuringen voor het register meetmiddelen (RME) van de RDW: één proces, zoals Registreren meetmiddel, en de keuringen erin zoals ze verstuurd zijn. De status: ready is met de hand gemaakt en moet nog in WEBREB worden verstuurd, sent is bij RME en wacht op het verslag, processed is door RME beantwoord, rejected is als geheel afgekeurd door RME (de fout staat erbij).',
    recognised_by: 'De bestandsnaam en de verwerkingscode, het moment van versturen en het aantal keuringen.',
)]
class RmeBatch extends Model
{
    use HasActivities;

    public const READY = 'ready';

    public const SENT = 'sent';

    public const PROCESSED = 'processed';

    public const REJECTED = 'rejected';

    public const LABELS = [
        self::READY => 'Met de hand te versturen',
        self::SENT => 'Bij RME, wacht op verslag',
        self::PROCESSED => 'Beantwoord door RME',
        self::REJECTED => 'Afgekeurd door RME',
    ];

    /** The names the assistant reads these columns by; its history is told by the RmeBatch signals. */
    protected array $activity_labels = [
        'status' => 'Status (RME)',
        'process' => 'Proces',
        'gateway' => 'Verbinding',
        'environment' => 'Omgeving',
        'reference' => 'Verwerkingscode',
        'filename' => 'Bestandsnaam',
        'record_count' => 'Aantal keuringen',
        'sent_at' => 'Verstuurd op',
        'sent_by' => 'Verstuurd door',
        'error' => 'Fout',
    ];

    protected array $activity_relations = ['sent_by' => ['sender', 'name']];

    protected $fillable = [
        'process', 'gateway', 'environment', 'reference', 'filename', 'contents', 'record_count',
        'status', 'sent_at', 'sent_by', 'error',
    ];

    protected $hidden = ['contents'];

    protected $casts = [
        'process' => RmeProcess::class,
        'sent_at' => 'datetime',
    ];

    /** How the assistant and the timelines name it. */
    public function historyLabel(): string
    {
        return 'RME-bestand ' . $this->filename;
    }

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

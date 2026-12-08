<?php

namespace App\Models\Rme;

use App\Models\Asset;
use App\Models\Traits\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A machine as RME knows it: since when it is registered there, and the few things
 * a registration asks that Lavoro has nowhere else (the date of its first keuring,
 * a remark, an NMi number of its own, the volgnummer of one part of a combined
 * meetmiddel).
 *
 * Its registration is told by RmeSubmissionAccepted when RME confirmed it, and by
 * RmeRegistrationMarked when someone said it was already there; not twice.
 *
 * @property int $asset_id
 * @property Carbon|null $registered_on
 * @property string|null $registered_via 'rme' or 'manual'
 * @property int|null $sequence_number
 */
class RmeAsset extends Model
{
    use RecordsHistory;

    protected $fillable = ['asset_id', 'registered_on', 'registered_via', 'first_inspection_on', 'nmi_certificate_number', 'sequence_number', 'remark'];

    protected $casts = [
        'registered_on' => 'date',
        'first_inspection_on' => 'date',
        'sequence_number' => 'integer',
    ];

    protected array $activity_labels = [
        'asset_id' => 'Machine',
        'first_inspection_on' => 'Datum eerste keuring (RME)',
        'nmi_certificate_number' => 'NMi-certificaatnummer',
        'sequence_number' => 'Volgnummer (RME)',
        'remark' => 'Opmerking (RME)',
    ];

    protected array $activity_relations = ['asset_id' => ['asset', 'serial_number']];

    protected array $activity_ignore = ['registered_on', 'registered_via'];

    protected array $activity_dates = ['first_inspection_on'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function isRegistered(): bool
    {
        return $this->registered_on !== null;
    }

    public function historyTimelines(string $action): array
    {
        return [$this->asset];
    }

    public function historyLabel(): ?string
    {
        return 'RME-gegevens';
    }
}

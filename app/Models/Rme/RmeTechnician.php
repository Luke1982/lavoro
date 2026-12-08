<?php

namespace App\Models\Rme;

use App\Models\Traits\RecordsHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A keurmeester as RME knows them: the name in the NMi recognition, which a WEBREB
 * file carries (without one, their own name is sent), and the keurmeester-ID the
 * RME-API asks for instead.
 *
 * @property int $user_id
 * @property string|null $name
 * @property string|null $code
 */
class RmeTechnician extends Model
{
    use RecordsHistory;

    protected $fillable = ['user_id', 'name', 'code'];

    protected array $activity_labels = [
        'user_id' => 'Gebruiker',
        'name' => 'Naam voor RME',
        'code' => 'Keurmeester-ID',
    ];

    protected array $activity_relations = ['user_id' => ['user', 'name']];

    /** Only on the settings page, to whoever manages RME. */
    protected array $activity_permissions = [
        'name' => 'rme.manage',
        'code' => 'rme.manage',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function historyTimelines(string $action): array
    {
        return [RmeSetting::current(), $this->user];
    }

    public function historyLabel(): ?string
    {
        return 'RME-keurmeester ' . $this->user?->name;
    }
}

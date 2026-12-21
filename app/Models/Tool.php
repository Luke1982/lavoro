<?php

namespace App\Models;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Tools\ToolMoved;
use App\Models\Traits\HasActivities;
use App\Models\Traits\HasSuppliers;
use App\Models\Traits\RecordsHistory;
use Database\Factories\ToolFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;

/**
 * A tool the company owns. Its code is what the QR code on its page carries:
 * typed in freely, unique within the customer, and made up when left empty so
 * every tool can be labelled. The supplier it was bought from is linked
 * through suppliables, as for a product or a material.
 *
 * @property string $name
 * @property string|null $model
 * @property string $code
 * @property int|null $vehicle_id
 * @property Carbon|null $next_service_date
 */
class Tool extends Model
{
    use HasActivities;

    /** @use HasFactory<ToolFactory> */
    use HasFactory;

    use HasSuppliers;
    use RecordsHistory;

    protected $fillable = [
        'name',
        'model',
        'code',
        'vehicle_id',
        'next_service_date',
    ];

    protected array $activity_labels = [
        'name' => 'Naam',
        'model' => 'Model',
        'code' => 'Code',
        'vehicle_id' => 'Voertuig',
        'next_service_date' => 'Volgende servicedatum',
    ];

    protected array $activity_relations = [
        'vehicle_id' => ['vehicle', 'name'],
    ];

    protected array $activity_dates = [
        'next_service_date',
    ];

    /** Reported by ToolMoved, with the vehicle names, on the tool and on both vehicles. */
    protected array $activity_ignore = [
        'vehicle_id',
    ];

    protected function casts(): array
    {
        return [
            'next_service_date' => 'date:Y-m-d',
        ];
    }

    /**
     * A tool that goes into a vehicle or out of one says so, however it got
     * there: its page, the vehicle's page, the scanner, the assistant or a
     * vehicle being deleted. The vehicles are looked up by id, not through the
     * relation, which may still hold the one it just left.
     */
    protected static function booted(): void
    {
        static::creating(function (self $tool) {
            if ($tool->code === null || $tool->code === '') {
                $tool->code = self::freshCode();
            }
        });

        static::created(function (self $tool) {
            if ($tool->vehicle_id !== null) {
                Signals::dispatch(new ToolMoved($tool, null, Vehicle::find($tool->vehicle_id)));
            }
        });

        static::updated(function (self $tool) {
            if ($tool->wasChanged('vehicle_id')) {
                Signals::dispatch(new ToolMoved($tool, Vehicle::find($tool->getOriginal('vehicle_id')), Vehicle::find($tool->vehicle_id)));
            }
        });
    }

    /** Letters and digits nobody misreads on a label: no I, O, 0 or 1. */
    private const CODE_CHARACTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** "GR-" and six of those characters, not yet taken. */
    public static function freshCode(): string
    {
        do {
            $code = 'GR-' . implode('', array_map(
                fn () => self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)],
                range(1, 6),
            ));
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** What its QR code carries: the address a scan opens, which finds the tool by its code. */
    public function labelUrl(): string
    {
        return route('tools.code', ['code' => $this->code]);
    }

    /**
     * The code in what a scanner read off a label: the label's QR code carries
     * the address labelUrl() makes, a code typed or read from a sticker is the
     * code itself.
     */
    public static function codeIn(string $scanned): string
    {
        $path = parse_url($scanned, PHP_URL_PATH);
        $prefix = '/tools/code/';

        return is_string($path) && str_contains($scanned, '://') && str_starts_with($path, $prefix)
            ? rawurldecode(substr($path, strlen($prefix)))
            : $scanned;
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function images(): MorphToMany
    {
        return $this->morphToMany(Image::class, 'imageable')
            ->withPivot(['main']);
    }

    /**
     * What happens to it also lands on the vehicle it lies in. Going in or out
     * of one is ToolMoved's, which lands on both. Its deletion also lands on the
     * suppliers it was bought from.
     *
     * @return array<int, Model|null>
     */
    public function historyTimelines(string $action): array
    {
        return [$this->vehicle, ...($action === 'deleted' ? $this->suppliersBeforeDelete() : [])];
    }

    /** What happens to a tool also lands on its vehicle: only whoever may read tools reads it there. */
    public function historyPermission(): ?string
    {
        return 'tool.read';
    }

    public function historyLabel(): ?string
    {
        return 'Gereedschap "' . $this->name . '"';
    }
}

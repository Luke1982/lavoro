<?php

namespace App\Models;

use App\Domain\Signals\Signals;
use App\Domain\Signals\Users\NameListChange;
use App\Domain\Signals\Vehicles\VehicleDriversChanged;
use App\Domain\Vehicles\VanStock;
use App\Models\Traits\HasActivities;
use App\Models\Traits\RecordsHistory;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A car, van or truck of the company. Who drives it is a userables row of type
 * 'driver'; the tools in it point at it from their side.
 *
 * @property string|null $license_plate
 * @property string|null $brand
 * @property string|null $model
 * @property Carbon|null $apk_expires_on
 * @property-read string $name
 */
class Vehicle extends Model
{
    use HasActivities;

    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    use RecordsHistory;

    public const PIVOT_TYPE = 'driver';

    protected $fillable = [
        'license_plate',
        'brand',
        'model',
        'apk_expires_on',
    ];

    protected $appends = ['name'];

    protected array $activity_labels = [
        'license_plate' => 'Kenteken',
        'brand' => 'Merk',
        'model' => 'Model',
        'apk_expires_on' => 'APK tot',
    ];

    protected array $activity_dates = [
        'apk_expires_on',
    ];

    protected function casts(): array
    {
        return [
            'apk_expires_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Its drivers and tools, taken just before it goes: the "Verwijderd" line
     * goes on their timelines, because the vehicle's own is gone with it.
     *
     * @var Collection<int, Model>|null
     */
    private ?Collection $linked_at_deletion = null;

    /**
     * A vehicle that is deleted unloads its tools and gives the materials in it
     * back to the warehouse, each with its own entry on the tool or material.
     */
    protected static function booted(): void
    {
        static::deleting(function (self $vehicle) {
            $tools = $vehicle->tools()->get();
            $vehicle->linked_at_deletion = $vehicle->drivers()->get()->concat($tools);
            $vehicle->drivers()->detach();

            foreach ($tools as $tool) {
                $tool->update(['vehicle_id' => null]);
            }

            $van_stock = app(VanStock::class);

            foreach ($vehicle->stock()->where('quantity', '>', 0)->with('material')->get() as $stock) {
                $van_stock->unload($vehicle, $stock->material, (float) $stock->quantity);
            }
        });
    }

    /** "Volkswagen Crafter (VX-123-B)", or whichever of those it has. */
    protected function name(): Attribute
    {
        return Attribute::get(function (): string {
            $make = trim(($this->brand ?? '') . ' ' . ($this->model ?? ''));

            return match (true) {
                $make !== '' && $this->license_plate !== null => $make . ' (' . $this->license_plate . ')',
                $make !== '' => $make,
                $this->license_plate !== null => $this->license_plate,
                default => 'Voertuig #' . $this->id,
            };
        });
    }

    public function drivers(): MorphToMany
    {
        return $this->morphToMany(User::class, 'userable', 'userables')
            ->withPivotValue('type', self::PIVOT_TYPE)
            ->withTimestamps();
    }

    public function tools(): HasMany
    {
        return $this->hasMany(Tool::class);
    }

    /** The materials in it and how many of each; changed only through VanStock. */
    public function stock(): HasMany
    {
        return $this->hasMany(VehicleStock::class);
    }

    /**
     * Makes exactly these people its drivers and says who came and who left.
     *
     * @param  array<int, int|string>  $user_ids
     */
    public function syncDrivers(array $user_ids): void
    {
        $names = fn () => $this->drivers()->withTrashed()->withoutSuperAdmins()->pluck('users.name', 'users.id')->all();
        $before = $names();

        $this->drivers()->sync($user_ids);

        $drivers = new NameListChange($before, $names());

        if (!$drivers->isEmpty()) {
            Signals::dispatch(new VehicleDriversChanged($this, $drivers));
        }
    }

    /** @return array<int, Model> */
    public function historyTimelines(string $action): array
    {
        return $action === 'deleted' ? ($this->linked_at_deletion ?? collect())->all() : [];
    }

    /** A deleted vehicle lands on its drivers and tools: only whoever may read vehicles reads it there. */
    public function historyPermission(): ?string
    {
        return 'vehicle.read';
    }

    public function historyLabel(): ?string
    {
        return 'Voertuig ' . $this->name;
    }
}

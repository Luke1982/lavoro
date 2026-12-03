<?php

namespace App\Models;

use App\Domain\Faults\FaultNumber;
use App\Domain\Signals\Faults\NominalChanged;
use App\Domain\Signals\Signals;
use Database\Factories\ServiceCheckFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceCheck extends Model
{
    /** @use HasFactory<ServiceCheckFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<string>
     */
    protected $fillable = [
        'name',
        'type',
        'order',
        'service_check_group_id',
        'nominal',
        'measurement_unit_id',
    ];

    protected $casts = [
        'nominal' => 'float',
    ];

    /** What the assistant calls the fields; a keurpunt has no timeline of its own. */
    protected array $activity_labels = [
        'name' => 'Keurpunt',
        'type' => 'Soort antwoord',
        'service_check_group_id' => 'Keurpuntgroep',
        'nominal' => 'Nominale waarde',
        'measurement_unit_id' => 'Eenheid',
    ];

    protected array $activity_relations = [
        'service_check_group_id' => ['group', 'name'],
        'measurement_unit_id' => ['measurementUnit', 'symbol'],
    ];

    /** The unit is part of what a numeric keurpunt is, wherever it is shown or judged. */
    protected $with = ['measurementUnit'];

    protected $appends = ['unit'];

    /** Another nominal value or unit moves every fault worked out from them, wherever the keurpunt was changed. */
    protected static function booted(): void
    {
        static::updated(function (ServiceCheck $check): void {
            if ($check->wasChanged(['nominal', 'measurement_unit_id'])) {
                Signals::dispatch(new NominalChanged($check));
            }
        });
    }

    public function measurementUnit(): BelongsTo
    {
        return $this->belongsTo(MeasurementUnit::class);
    }

    /** The symbol of its unit, "bar", as every page and the fault rules read it. */
    protected function unit(): Attribute
    {
        return Attribute::get(fn () => $this->measurementUnit?->symbol);
    }

    /** The value, with its unit, that names a numeric keurpunt everywhere: "1.000 N". */
    public function nominalLabel(): ?string
    {
        if ($this->nominal === null) {
            return null;
        }

        return trim(FaultNumber::format($this->nominal) . ' ' . $this->unit);
    }

    public function values()
    {
        return $this->hasMany(ServiceCheckValue::class)->orderBy('order');
    }

    public function productTypes()
    {
        return $this->morphToMany(ProductType::class, 'producttypeable');
    }

    public function group()
    {
        return $this->belongsTo(ServiceCheckGroup::class, 'service_check_group_id');
    }
}

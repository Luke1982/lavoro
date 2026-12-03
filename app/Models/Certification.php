<?php

namespace App\Models;

use App\Models\Traits\HasActivities;
use App\Models\Traits\RecordsHistory;
use Database\Factories\CertificationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Collection;

/**
 * Something a person can be certified for: NEN 3140, ISO 9001, VCA. Who holds it,
 * and until when, is a userables row of type 'certified'; which keuringen ask
 * for it is its products and product types (CertifiedWork).
 */
class Certification extends Model
{
    use HasActivities;

    /** @use HasFactory<CertificationFactory> */
    use HasFactory;

    use RecordsHistory;

    public const PIVOT_TYPE = 'certified';

    protected $fillable = [
        'name',
        'description',
    ];

    protected array $activity_labels = [
        'name' => 'Naam',
        'description' => 'Omschrijving',
    ];

    /**
     * Everyone who held it, taken just before it goes: the "Verwijderd" line goes
     * on their timelines, because the certification's own is gone with it.
     *
     * @var Collection<int, User>|null
     */
    private ?Collection $holders_at_deletion = null;

    protected static function booted(): void
    {
        static::deleting(function (self $certification) {
            $certification->holders_at_deletion = $certification->users()->get();
            $certification->users()->detach();
        });
    }

    public function users(): MorphToMany
    {
        return $this->morphToMany(User::class, 'userable', 'userables')
            ->withPivotValue('type', self::PIVOT_TYPE)
            ->withPivot('valid_until')
            ->withTimestamps();
    }

    /** Product types whose machines, and those of every type under them, need it for a keuring. */
    public function productTypes(): MorphToMany
    {
        return $this->morphedByMany(ProductType::class, 'certificationable')->withTimestamps();
    }

    /** Products whose machines need it for a keuring. */
    public function products(): MorphToMany
    {
        return $this->morphedByMany(Product::class, 'certificationable')->withTimestamps();
    }

    /** @return array<int, User> */
    public function historyTimelines(string $action): array
    {
        return $action === 'deleted' ? ($this->holders_at_deletion ?? collect())->all() : [];
    }

    public function historyLabel(): ?string
    {
        return 'Certificering "' . $this->name . '"';
    }
}

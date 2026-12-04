<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Concept;
use App\Models\Traits\RecordsHistory;
use App\Support\AddressFormatter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Concept(
    what: 'Een adres van een klant waar gewerkt wordt, naast of in plaats van het hoofdadres: een gebouw of vestiging. "Plaats" of "klantplaats" is de plaats (city) van de klant, geen locatie.',
    recognised_by: 'De naam en het adres, met de klant.',
)]
class Location extends Model
{
    use HasFactory;
    use RecordsHistory;

    protected array $activity_labels = [
        'customer_id' => 'Klant',
        'title' => 'Naam',
        'location_code' => 'Locatiecode',
        'address' => 'Adres',
        'postal_code' => 'Postcode',
        'city' => 'Plaats',
        'country' => 'Land',
    ];

    protected array $activity_relations = [
        'customer_id' => ['customer', 'name'],
    ];

    /** Coordinates are worked out from the address; the address change is the fact. */
    protected array $activity_ignore = [
        'lat',
        'lon',
    ];

    protected $fillable = [
        'customer_id',
        'title',
        'location_code',
        'address',
        'postal_code',
        'city',
        'country',
        'lat',
        'lon',
    ];

    /** A location has no timeline of its own: what happens to it is news at its customer. */
    public function historyTimelines(string $action): array
    {
        return [$this->customer];
    }

    public function historyLabel(): ?string
    {
        return 'Locatie ' . $this->displayName();
    }

    /** What a location is called wherever it is named: its title, or its address when it has none. */
    public function displayName(): string
    {
        return $this->title ?: $this->addressLine();
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function assets()
    {
        return $this->hasMany(Asset::class);
    }

    public function serviceOrders()
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function events()
    {
        return $this->hasMany(Event::class);
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * Locaties waar de zoekterm ergens in past.
     *
     * Alles wat een locatie aanwijst telt mee, het hele adres inbegrepen: een
     * locatie wordt net zo vaak op de straat of de postcode gezocht als op de
     * naam. De kolommen staan hier één keer, zodat elke zoekingang dezelfde
     * locatie vindt.
     *
     * @param  string  $like  Patroon uit SearchTerm::like(), dus met de jokertekens er al uit.
     */
    public function scopeMatchesText($query, string $like)
    {
        return $query->where(fn ($q) => $q
            ->where('title', 'like', $like)
            ->orWhere('location_code', 'like', $like)
            ->orWhere('address', 'like', $like)
            ->orWhere('postal_code', 'like', $like)
            ->orWhere('city', 'like', $like)
            ->orWhere('country', 'like', $like));
    }

    public function addressLine(): string
    {
        return AddressFormatter::format($this->address, $this->postal_code, $this->city) ?? '';
    }

    /**
     * The shape a location picker offers: the title with its city, and the
     * address fields a form copies over when the location is picked.
     *
     * @return array<string, mixed>
     */
    public function toComboOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->city ? $this->title . ' – ' . $this->city : $this->title,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'city' => $this->city,
            'search' => implode(' ', array_filter([
                $this->location_code,
                $this->address,
                $this->postal_code,
                $this->country,
            ])),
        ];
    }
}

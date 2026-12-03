<?php

namespace App\Models;

use App\Domain\Assistant\Reading\Concept;
use App\Models\Traits\HasActivities;
use App\Models\Traits\HasCustomFields;
use App\Models\Traits\HasIntegrations;
use App\Models\Traits\RecordsHistory;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Concept(
    what: 'Een bedrijf of particulier waarvoor gewerkt wordt. Machines, werkbonnen, storingen, contracten, offertes en projecten horen bij een klant.',
    recognised_by: 'De naam en de plaats.',
)]
class Customer extends Model
{
    use HasActivities;
    use HasCustomFields;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use HasIntegrations;
    use RecordsHistory;

    public const SENSITIVE_ATTRIBUTES = [
        'iban',
        'vat_number',
    ];

    protected array $activity_labels = [
        'quotes_email' => 'Offerte e-mail',
        'website' => 'Website',
        'country' => 'Land',
        'postal_address' => 'Postadres',
        'postal_postal_code' => 'Postcode postadres',
        'postal_city' => 'Plaats postadres',
        'postal_country' => 'Land postadres',
        'chamber_of_commerce_number' => 'KvK-nummer',
        'location_code' => 'Locatiecode',
        'billing_customer_id' => 'Factuurklant',
        'name' => 'Naam',
        'email' => 'E-mail',
        'invoice_email' => 'Factuur e-mail',
        'phone' => 'Telefoon',
        'mobile' => 'Mobiel',
        'address' => 'Adres',
        'postal_code' => 'Postcode',
        'city' => 'Plaats',
        'iban' => 'IBAN',
        'vat_number' => 'BTW-nummer',
        'contactname' => 'Contactpersoon',
    ];

    protected array $activity_ignore = [
        'lat',
        'lon',
    ];

    /** Fields whose entries are gated behind a permission. */
    protected array $activity_permissions = [
        'iban' => 'customer.see_sensitive',
        'vat_number' => 'customer.see_sensitive',
    ];

    protected $fillable = [
        'name',
        'email',
        'invoice_email',
        'quotes_email',
        'phone',
        'mobile',
        'website',
        'address',
        'postal_code',
        'city',
        'country',
        'postal_address',
        'postal_postal_code',
        'postal_city',
        'postal_country',
        'iban',
        'vat_number',
        'chamber_of_commerce_number',
        'contactname',
        'location_code',
        'billing_customer_id',
        'lat',
        'lon',
    ];

    /**
     * Hidden by default because a customer travels along on nearly every page.
     * The customer pages make them visible for whoever may see them; their
     * changes still reach the trail, gated by $activity_permissions.
     */
    protected $hidden = self::SENSITIVE_ATTRIBUTES;

    public ?int $upcoming_asset_days = null;

    /**
     * Customers are read all or nothing: whoever may read customers reads every
     * one of them, mirroring CustomerPolicy.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user?->can('viewAny', self::class)) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Root machines only. Children carry no customer_id, so they fall outside this
     * relation by construction — use assetTree() when the whole tree is wanted.
     */
    public function assets()
    {
        return $this->hasMany(Asset::class)->orderBy('next_service_date');
    }

    /**
     * Every machine belonging to this customer at any depth: the roots plus each
     * descendant hanging under them; with visible_to, only the ones that person
     * may open.
     *
     * @param  array<int, string>  $with
     * @return Collection<int, Asset>
     */
    public function assetTree(array $with = [], ?User $visible_to = null): Collection
    {
        $ids = Asset::treeIdsForCustomers([$this->id]);

        return Asset::query()
            ->when($visible_to, fn ($assets) => $assets->visibleTo($visible_to))
            ->whereIn('assets.id', $ids)
            ->with($with)
            ->orderBy('next_service_date')
            ->get();
    }

    public function locations()
    {
        return $this->hasMany(Location::class)->orderBy('title');
    }

    public function activeAssets()
    {
        return $this->hasMany(Asset::class)
            ->where('status', 'Actief')
            ->orderBy('next_service_date');
    }

    public function maintenanceContracts()
    {
        return $this->hasMany(MaintenanceContract::class)->orderByDesc('start_date');
    }

    public function upcomingAssets()
    {
        return $this->hasMany(Asset::class)
            ->where('next_service_date', '>=', now())
            ->where('next_service_date', '<=', now()->addDays($this->upcoming_asset_days ?? 30))
            ->where('status', 'Actief')
            ->orderBy('next_service_date');
    }

    public function expiredAssets()
    {
        return $this->hasMany(Asset::class)
            ->where('next_service_date', '<', now())
            ->where('status', 'Actief')
            ->orderBy('next_service_date', 'desc');
    }

    /**
     * Storingen on the root machines only. Machines inside a bundle carry no customer_id,
     * so their storingen fall outside this relation — use ticketTree() for the whole tree.
     */
    public function tickets()
    {
        return $this->hasManyThrough(
            Ticket::class,
            Asset::class,
            'customer_id',
            'asset_id',
            'id',
            'id'
        );
    }

    /**
     * Every storing on this customer's machines at any depth. A machine hanging in a
     * bundle carries no customer_id of its own, so tickets() drops its storingen by
     * construction — use this wherever the whole tree is meant.
     *
     * @param  array<int, string>  $with
     * @return Collection<int, Ticket>
     */
    public function ticketTree(array $with = []): Collection
    {
        return Ticket::query()
            ->whereIn('asset_id', Asset::treeIdsForCustomers([$this->id]))
            ->with($with)
            ->orderByDesc('created_at')
            ->get();
    }

    public function openTickets(): HasManyThrough
    {
        $relation = $this->hasManyThrough(
            Ticket::class,
            Asset::class,
            'customer_id',
            'asset_id',
            'id',
            'id'
        );
        $relation->getQuery()->where('tickets.status', 'Open');

        return $relation;
    }

    public function pendingTickets(): HasManyThrough
    {
        $relation = $this->hasManyThrough(
            Ticket::class,
            Asset::class,
            'customer_id',
            'asset_id',
            'id',
            'id'
        );
        $relation->getQuery()->where('tickets.status', 'In behandeling');

        return $relation;
    }

    public function closedTickets(): HasManyThrough
    {
        $relation = $this->hasManyThrough(
            Ticket::class,
            Asset::class,
            'customer_id',
            'asset_id',
            'id',
            'id'
        );
        $relation->getQuery()->where('tickets.status', 'Gesloten');

        return $relation;
    }

    public function serviceOrders()
    {
        return $this->hasMany(ServiceOrder::class);
    }

    public function projects()
    {
        return $this->hasMany(Project::class)->orderBy('start_date');
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class)->orderByDesc('quote_date');
    }

    public function billingCustomer()
    {
        return $this->belongsTo(self::class, 'billing_customer_id');
    }

    public function contacts()
    {
        return $this->morphToMany(Contact::class, 'contactable')->withTimestamps();
    }

    /** @return array<int, array{id: int, name: string}> the contacts, for a picker */
    public function contactOptions(): array
    {
        return $this->contacts()->orderBy('first_name')->orderBy('last_name')->get()
            ->map(fn (Contact $contact) => ['id' => $contact->id, 'name' => $contact->full_name])
            ->all();
    }

    /**
     * Above this many customers a combobox stops holding them all and searches
     * server-side instead, through ComboSearchController.
     */
    public const COMBO_AJAX_THRESHOLD = 50;

    /**
     * The shape a customer combobox expects. The city rides along in the name so
     * two Jansens can be told apart, and the bare name rides along beside it for
     * whoever needs the customer's actual name rather than the list label.
     *
     * @return array{id: int, name: string, plain_name: string}
     */
    public function toComboOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->city ? $this->name . ' – ' . $this->city : $this->name,
            'plain_name' => $this->name,
        ];
    }
}

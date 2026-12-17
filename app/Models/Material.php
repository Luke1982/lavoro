<?php

namespace App\Models;

use App\Actions\Quotes\RemoveProductMaterialDefaultAction;
use App\Actions\Suppliers\SupplierLinkAction;
use App\Domain\Assistant\Reading\Concept;
use App\Models\Traits\HasActivities;
use App\Models\Traits\HasIntegrations;
use App\Models\Traits\RecordsHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property bool $divisable
 * @property bool $is_active
 * @property bool $is_service
 */
#[Concept(
    what: 'Een artikel uit de materiaallijst dat op werkbonnen geboekt wordt, met prijs en eenheid.',
    recognised_by: 'De omschrijving en het artikelnummer.',
)]
class Material extends Model
{
    use HasActivities;
    use HasIntegrations;
    use RecordsHistory;

    public const FINANCIAL_ATTRIBUTES = [
        'cost_price',
    ];

    protected array $activity_labels = [
        'description' => 'Omschrijving',
        'material_category_id' => 'Categorie',
        'material_usage_unit_id' => 'Eenheid',
        'vendor_code' => 'Leverancierscode',
        'divisable' => 'Deelbaar',
        'is_service' => 'Dienst',
        'name' => 'Naam',
        'price' => 'Prijs',
        'cost_price' => 'Kostprijs',
        'stock' => 'Voorraad',
        'min_stock' => 'Minimale voorraad',
        'max_stock' => 'Maximale voorraad',
        'is_active' => 'Actief',
        'code' => 'Code',
        'ledger_account_id' => 'Grootboekrekening',
    ];

    protected array $activity_relations = [
        'material_category_id' => ['category', 'name'],
        'material_usage_unit_id' => ['usageUnit', 'name'],
        'ledger_account_id' => ['ledgerAccount', 'label'],
    ];

    protected array $activity_ignore = [];

    /** Fields whose entries are gated behind a permission. */
    protected array $activity_permissions = [
        'cost_price' => 'material.see_financials',
    ];

    protected $fillable = [
        'name',
        'description',
        'material_category_id',
        'material_usage_unit_id',
        'price',
        'code',
        'vendor_code',
        'cost_price',
        'divisable',
        'is_active',
        'is_service',
        'stock',
        'min_stock',
        'max_stock',
        'ledger_account_id',
    ];

    /**
     * Hidden by default because a material travels along on every werkbon it is
     * booked on. The material page makes it visible for whoever may see it; its
     * changes still reach the trail, gated by $activity_permissions.
     */
    protected $hidden = self::FINANCIAL_ATTRIBUTES;

    protected $casts = [
        'divisable' => 'boolean',
        'is_active' => 'boolean',
        'is_service' => 'boolean',
    ];

    /**
     * The suppliers it was bought from at the moment it was deleted. Its links to
     * them are taken off before it goes, so they are read just before.
     *
     * @var array<int, Supplier>
     */
    private array $linked_before_delete = [];

    /**
     * A material that goes is taken off its suppliers and out of the standard and
     * installation materials of every product, one by one, so each of them says so
     * on its timeline. Nothing else would: the supplier links are a morph pivot the
     * database knows nothing about, and the product's materials are rows of
     * productables, a morph the database cannot cascade either.
     */
    protected static function booted(): void
    {
        static::deleting(function (Material $material): void {
            $links = app(SupplierLinkAction::class);
            $material->linked_before_delete = $material->suppliers()->get()->all();

            foreach ($material->linked_before_delete as $supplier) {
                $links->unlink($material, $supplier);
            }

            $remove_default = app(RemoveProductMaterialDefaultAction::class);

            Productable::with(['product.brand', 'material'])
                ->where('productable_type', Material::class)
                ->where('productable_id', $material->id)
                ->get()
                ->each(fn (Productable $default) => $remove_default->execute($default));
        });
    }

    /**
     * A material that is deleted takes its own timeline with it; the suppliers it
     * was bought from say so.
     */
    public function historyTimelines(string $action): array
    {
        return $action === 'deleted' ? $this->linked_before_delete : [];
    }

    public function historyLabel(): ?string
    {
        return 'Materiaal ' . ($this->name ?? $this->id);
    }

    public function category()
    {
        return $this->belongsTo(MaterialCategory::class, 'material_category_id');
    }

    public function usageUnit()
    {
        return $this->belongsTo(MaterialUsageUnit::class, 'material_usage_unit_id');
    }

    /** The other units it can be booked in, beside its own usage unit. */
    public function units(): HasMany
    {
        return $this->hasMany(MaterialUnit::class)->with('usageUnit')->orderBy('factor')->chaperone();
    }

    /**
     * One of its other units by id: null for its own usage unit, and for an id
     * that is not one of its units.
     */
    public function findUnit(int|string|null $material_unit_id): ?MaterialUnit
    {
        return $material_unit_id === null ? null : $this->units->firstWhere('id', (int) $material_unit_id);
    }

    /** As findUnit(), for an id somebody gave: one that is not one of its units is refused. */
    public function unitOf(int|string|null $material_unit_id): ?MaterialUnit
    {
        $unit = $this->findUnit($material_unit_id);

        if ($unit === null && $material_unit_id !== null) {
            throw new InvalidArgumentException('Unit ' . $material_unit_id . ' is not a unit of material ' . $this->id . '.');
        }

        return $unit;
    }

    /** The name of one of its units by id, or of its own usage unit for none. */
    public function unitName(int|string|null $material_unit_id): ?string
    {
        return $this->findUnit($material_unit_id)?->name ?? $this->usageUnit?->name;
    }

    /**
     * What one of a booked line's unit sells for: that unit's own price, or the
     * material's price times how many of its own unit the line counted one as
     * when it was booked.
     */
    public function lineUnitPrice(object $pivot): float
    {
        return $this->findUnit($pivot->material_unit_id ?? null)?->price
            ?? round((float) $this->price * (float) ($pivot->unit_factor ?? 1), 2);
    }

    /** What one of a booked line's unit cost to buy: the cost price per own unit, times the line's factor. */
    public function lineUnitCostPrice(object $pivot): float
    {
        return round((float) $this->cost_price * (float) ($pivot->unit_factor ?? 1), 2);
    }

    /**
     * Leaves its sale prices out when it is sent to a screen: its own and those
     * of its other units. For whoever may not see them.
     */
    public function hidePrices(): static
    {
        $this->makeHidden('price');

        if ($this->relationLoaded('units')) {
            $this->units->each->makeHidden('price');
        }

        return $this;
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }

    public function images()
    {
        return $this->morphToMany(Image::class, 'imageable')
            ->withPivot(['main']);
    }

    /** How many lie in each vehicle, beside the warehouse count in stock. */
    public function vehicleStocks(): HasMany
    {
        return $this->hasMany(VehicleStock::class);
    }

    /**
     * Moves the warehouse count by $change and hands back the count before and
     * after. Through the query builder, so the stock column raises no generic
     * "Voorraad" entry: the named signal of every caller already tells the
     * movement, with these two values. This material is told the new count, so
     * nobody reads the old one off it.
     *
     * @return array{0: float, 1: float}
     */
    public function moveStock(float $change): array
    {
        $stock = self::query()->whereKey($this->getKey());
        $stock_before = (float) (clone $stock)->value('stock');

        (clone $stock)->increment('stock', $change);

        $stock_after = (float) (clone $stock)->value('stock');

        $this->forceFill(['stock' => $stock_after])->syncOriginalAttribute('stock');

        return [$stock_before, $stock_after];
    }

    public function suppliers()
    {
        return $this->morphToMany(Supplier::class, 'suppliable')
            ->withPivot('article_number', 'is_preferred')
            ->withTimestamps();
    }
}

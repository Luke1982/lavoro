<?php

namespace App\Domain\Signals\Quotes;

use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\ChangeSentence;
use App\Enums\DefaultMaterialPrompts;
use App\Models\Materiable;
use App\Models\Product;
use App\Models\Productable;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Model;

/**
 * A material was set to come along with a product on quotes, or how it comes
 * along changed: the quantity, or whether it is added, asked or suggested.
 */
class ProductMaterialDefaultSet extends BaseSignal
{
    private const LABELS = [
        'quantity' => 'Aantal per stuk',
        'material_unit_id' => 'Eenheid',
        'prompt' => 'Meenemen',
        'unless_productable_ids' => 'Niet nodig met',
    ];

    /** What a row of the list is called in a sentence. */
    protected const NOUN = 'Standaardmateriaal';

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $fields  field => [before, after]; before is null for a new one
     */
    public function __construct(
        public Product $product,
        public Materiable $default,
        public bool $is_new,
        public array $fields,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'product.material_default_set';
    }

    public static function label(): string
    {
        return 'Standaardmateriaal ingesteld';
    }

    public function subject(): Model
    {
        return $this->product;
    }

    public function activityCategory(): string
    {
        return $this->is_new ? 'created' : 'updated';
    }

    public function activityDescription(): ?string
    {
        $product = $this->product->display_name ?? 'product ' . $this->product->id;

        return $this->is_new
            ? static::NOUN . ' toegevoegd aan ' . $product . ': ' . $this->default->material?->name
                . ' (' . $this->newDetails() . ')'
            : static::NOUN . ' bij ' . $product . ': ' . ChangeSentence::of($this->changes());
    }

    /** What a new row says between brackets after its material. */
    protected function newDetails(): string
    {
        return $this->perPiece() . ', '
            . mb_strtolower((string) $this->default->prompt?->label());
    }

    public function changes(): array
    {
        $changes = [];

        foreach ($this->fields as $field => [$before, $after]) {
            $changes[] = [
                'field' => $field,
                'label' => (self::LABELS[$field] ?? $field) . ' (' . $this->default->material?->name . ')',
                'old_value' => $before instanceof DefaultMaterialPrompts ? $before->value : $before,
                'new_value' => $after instanceof DefaultMaterialPrompts ? $after->value : $after,
                'old_label' => $this->fieldLabel($field, $before),
                'new_label' => $this->fieldLabel($field, $after),
            ];
        }

        return $changes;
    }

    /** "2,5 meter per stuk": the quantity, in the unit the row counts in. */
    protected function perPiece(): string
    {
        $unit = $this->default->material?->unitName($this->default->material_unit_id);

        return Quantity::human($this->default->quantity) . ($unit ? ' ' . $unit : '') . ' per stuk';
    }

    private function fieldLabel(string $field, mixed $value): ?string
    {
        return match ($field) {
            'unless_productable_ids' => self::partNames($value),
            'material_unit_id' => $this->default->material?->unitName($value),
            default => self::readable($value),
        };
    }

    /** The optional parts rows of the parts list stand for, by name: "A of B". */
    protected static function partNames(mixed $productable_ids): ?string
    {
        $ids = is_string($productable_ids) ? json_decode($productable_ids, true) : $productable_ids;

        if (!is_array($ids) || $ids === []) {
            return null;
        }

        $parts = Productable::with('childProduct.brand')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)
            ->map(fn ($id) => $parts->get($id)?->childProduct?->display_name ?? 'onderdeel ' . $id)
            ->join(', ', ' of ');
    }

    private static function readable(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof DefaultMaterialPrompts => $value->label(),
            default => Quantity::human($value),
        };
    }
}

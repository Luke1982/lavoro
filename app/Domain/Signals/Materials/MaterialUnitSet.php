<?php

namespace App\Domain\Signals\Materials;

use App\Domain\Signals\BaseSignal;
use App\Domain\Signals\ChangeSentence;
use App\Models\Material;
use App\Models\MaterialUnit;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\Model;

/**
 * A material can be booked in another unit, or that unit changed: how many of
 * the material's own unit it holds, or its own sale price.
 */
class MaterialUnitSet extends BaseSignal
{
    private const LABELS = [
        'factor' => 'Inhoud',
        'price' => 'Verkoopprijs',
    ];

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $fields  field => [before, after]; before is null for a new one
     */
    public function __construct(
        public Material $material,
        public MaterialUnit $unit,
        public bool $is_new,
        public array $fields,
    ) {
        parent::__construct();
    }

    public static function key(): string
    {
        return 'material.unit_set';
    }

    public static function label(): string
    {
        return 'Eenheid ingesteld';
    }

    public function subject(): Model
    {
        return $this->material;
    }

    public function activityCategory(): string
    {
        return $this->is_new ? 'created' : 'updated';
    }

    public function activityDescription(): ?string
    {
        $own = $this->material->usageUnit?->name ?? 'eenheid';

        return $this->is_new
            ? 'Eenheid ' . $this->unit->name . ' toegevoegd aan ' . $this->material->name . ': '
                . ($this->unit->factor === null
                    ? 'zonder inhoud, de voorraad blijft gelijk'
                    : '1 ' . $this->unit->name . ' is ' . Quantity::human($this->unit->factor) . ' ' . $own)
                . ($this->unit->price !== null ? ', ' . Money::euros($this->unit->price) : '')
            : 'Eenheid ' . $this->unit->name . ' bij ' . $this->material->name . ': ' . ChangeSentence::of($this->changes());
    }

    public function changes(): array
    {
        $changes = [];

        foreach ($this->fields as $field => [$before, $after]) {
            $changes[] = [
                'field' => $field,
                'label' => (self::LABELS[$field] ?? $field) . ' (' . $this->unit->name . ')',
                'old_value' => $before,
                'new_value' => $after,
                'old_label' => self::readable($field, $before),
                'new_label' => self::readable($field, $after),
            ];
        }

        return $changes;
    }

    private static function readable(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            $field === 'price' => Money::euros($value),
            default => Quantity::human($value),
        };
    }
}

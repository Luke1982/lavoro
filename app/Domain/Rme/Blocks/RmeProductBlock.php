<?php

namespace App\Domain\Rme\Blocks;

use App\Domain\ModuleFields\ModuleField;
use App\Domain\Rme\InstrumentKind;
use App\Models\Product;
use App\Models\Rme\RmeProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Whether a product's machines are meetmiddelen for RME, of which kind, and the
 * NMi certificate number of the model. Without a kind its machines are never
 * reported; taking the kind away takes the number with it.
 *
 * @extends RmeBlock<Product>
 */
final class RmeProductBlock extends RmeBlock
{
    public function key(): string
    {
        return 'rme.product';
    }

    public function model(): string
    {
        return Product::class;
    }

    protected function table(): string
    {
        return RmeProduct::class;
    }

    public function subtitle(): string
    {
        return 'Machines van dit product gaan naar RME als het een meetmiddel is.';
    }

    public function fields(Model $record): array
    {
        $row = $this->row($record);

        $fields = [
            ModuleField::select('instrument_kind', 'Soort meetmiddel', $row?->instrument_kind, InstrumentKind::options())
                ->placeholder('Geen meetmiddel'),
        ];

        if ($row !== null) {
            $fields[] = ModuleField::text('nmi_certificate_number', 'NMi-certificaatnummer', $row->nmi_certificate_number)
                ->help('Geldt voor elke machine van dit product, tenzij de machine een eigen nummer heeft.');
        }

        return $fields;
    }

    public function rules(Model $record): array
    {
        return [
            'instrument_kind' => ['sometimes', 'nullable', Rule::enum(InstrumentKind::class)],
            'nmi_certificate_number' => $this->row($record) === null
                ? ['prohibited']
                : ['sometimes', 'nullable', 'string', 'max:' . $this->max('certificate_number', 40), 'regex:' . self::CHARACTERS],
        ];
    }

    public function messages(): array
    {
        return [
            'nmi_certificate_number.prohibited' => 'Kies eerst het soort meetmiddel.',
            'nmi_certificate_number.regex' => self::CHARACTERS_MESSAGE,
        ];
    }

    public function save(Model $record, array $values): void
    {
        $row = $this->rowOrNew($record)->fill($values);

        $this->saveOrRemove($row, blank($row->instrument_kind));
    }
}

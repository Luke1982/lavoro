<?php

namespace App\Domain\Rme\Blocks;

use App\Domain\ModuleFields\ModuleField;
use App\Domain\Signals\Rme\RmeRegistrationMarked;
use App\Domain\Signals\Signals;
use App\Models\Asset;
use App\Models\Rme\RmeAsset;
use App\Models\Rme\RmeProduct;
use Illuminate\Database\Eloquent\Model;

/**
 * A meetmiddel as RME knows it: whether it is in RME already, which decides if its
 * next keuring registers it or reports a result, and the few things a registration
 * asks that Lavoro keeps nowhere else. Only on machines of a meetmiddel product.
 *
 * @extends RmeBlock<Asset>
 */
final class RmeAssetBlock extends RmeBlock
{
    public function key(): string
    {
        return 'rme-asset';
    }

    public function model(): string
    {
        return Asset::class;
    }

    protected function table(): string
    {
        return RmeAsset::class;
    }

    public function subtitle(): string
    {
        return 'Dit is een meetmiddel: de keuringen gaan naar RME.';
    }

    public function appliesTo(Model $record): bool
    {
        return $this->product($record) !== null;
    }

    public function fields(Model $record): array
    {
        $row = $this->row($record);
        $product = $this->product($record);

        return [
            ModuleField::boolean('registered', 'Staat in RME', $row?->isRegistered() ?? false)
                ->help($row?->isRegistered()
                    ? ($row->registered_via === 'rme' ? 'Door RME bevestigd op ' : 'Sinds ') . $row->registered_on->format('d-m-Y')
                        . '. Volgende keuringen gaan als keuringsresultaat.'
                    : 'Nog niet: de volgende keuring registreert de machine in RME.'),
            ModuleField::date('first_inspection_on', 'Datum eerste keuring', $row?->first_inspection_on?->toDateString())
                ->placeholder('De datum van de keuring')
                ->help('Alleen voor de registratie.'),
            ModuleField::text('nmi_certificate_number', 'NMi-certificaatnummer', $row?->nmi_certificate_number)
                ->placeholder($product->nmi_certificate_number ? 'Van het product: ' . $product->nmi_certificate_number : 'Nog niet ingesteld'),
            ModuleField::text('sequence_number', 'Volgnummer', $row?->sequence_number === null ? null : (string) $row->sequence_number)
                ->help('Alleen bij een onderdeel van een gecombineerd meetmiddel.'),
            ModuleField::text('remark', 'Opmerking voor RME', $row?->remark),
        ];
    }

    public function rules(Model $record): array
    {
        return [
            'registered' => ['sometimes', 'boolean'],
            'first_inspection_on' => ['sometimes', 'nullable', 'date'],
            'nmi_certificate_number' => ['sometimes', 'nullable', 'string', 'max:' . $this->max('certificate_number', 40), 'regex:' . self::CHARACTERS],
            'sequence_number' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99999'],
            'remark' => ['sometimes', 'nullable', 'string', 'max:' . $this->max('remark', 100), 'regex:' . self::CHARACTERS],
        ];
    }

    public function messages(): array
    {
        return [
            'nmi_certificate_number.regex' => self::CHARACTERS_MESSAGE,
            'remark.regex' => self::CHARACTERS_MESSAGE,
        ];
    }

    public function save(Model $record, array $values): void
    {
        $row = $this->rowOrNew($record);
        $row->fill(collect($values)->except('registered')->all());

        $was_registered = $row->isRegistered();
        $registered = array_key_exists('registered', $values) ? (bool) $values['registered'] : $was_registered;

        if ($registered !== $was_registered) {
            $row->fill([
                'registered_on' => $registered ? now()->toDateString() : null,
                'registered_via' => $registered ? 'manual' : null,
            ]);
        }

        $row->save();

        if ($registered !== $was_registered) {
            Signals::dispatch(new RmeRegistrationMarked($row, $registered));
        }
    }

    private function product(Asset $asset): ?RmeProduct
    {
        return $asset->product_id ? RmeProduct::query()->where('product_id', $asset->product_id)->first() : null;
    }
}

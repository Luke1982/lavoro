<?php

namespace App\Http\Requests\Concerns;

use App\Models\Supplier;
use App\Models\Tool;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a tool may hold, the same on creating and on editing it. Its code is
 * free text, unique within the customer, because the QR code carries it. A
 * supplier or vehicle is only picked by whoever may see the list it comes from.
 * The supplier is not a column of the tool but a link (pickedSupplier).
 *
 * @mixin FormRequest
 */
trait ValidatesTools
{
    /** @return array<string, array<int, mixed>> */
    protected function toolRules(?Tool $tool): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'code' => ['string', 'max:100', Rule::unique('tools', 'code')->ignore($tool)],
            'supplier_id' => [Rule::prohibitedIf(fn () => !$this->user()->can('viewAny', Supplier::class)), 'nullable', 'integer', Rule::exists('suppliers', 'id')],
            'vehicle_id' => [Rule::prohibitedIf(fn () => !$this->user()->can('viewAny', Vehicle::class)), 'nullable', 'integer', Rule::exists('vehicles', 'id')],
            'next_service_date' => ['nullable', 'date'],
        ];
    }

    /** The supplier picked in supplier_id, or null when none was. */
    public function pickedSupplier(): ?Supplier
    {
        $supplier_id = $this->validated('supplier_id');

        return $supplier_id === null ? null : Supplier::find($supplier_id);
    }

    /** @return array<string, string> */
    protected function toolMessages(): array
    {
        return [
            'name.required' => 'Naam is verplicht.',
            'code.required' => 'Een code is verplicht: de QR-code van dit gereedschap draagt hem.',
            'code.unique' => 'Deze code is al in gebruik bij ander gereedschap.',
            'supplier_id.prohibited' => 'Je mag geen leveranciers bekijken, en dus ook geen leverancier kiezen.',
            'vehicle_id.prohibited' => 'Je mag geen voertuigen bekijken, en dus ook geen voertuig kiezen.',
        ];
    }

    protected function trimCode(): void
    {
        if (is_string($this->input('code'))) {
            $code = trim($this->input('code'));
            $this->merge(['code' => $code === '' ? null : $code]);
        }
    }
}

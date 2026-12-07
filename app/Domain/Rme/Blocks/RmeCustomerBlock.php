<?php

namespace App\Domain\Rme\Blocks;

use App\Domain\ModuleFields\ModuleField;
use App\Models\Customer;
use App\Models\Rme\RmeCustomer;
use Illuminate\Database\Eloquent\Model;

/**
 * The numbers the RDW knows a customer by: the KI-nummer for WEBREB files and the
 * bedrijfsnummer for the RME-API. Both emptied, the customer has none.
 *
 * @extends RmeBlock<Customer>
 */
final class RmeCustomerBlock extends RmeBlock
{
    private const FIELDS = ['ki_number', 'company_number'];

    public function key(): string
    {
        return 'rme.customer';
    }

    public function model(): string
    {
        return Customer::class;
    }

    protected function table(): string
    {
        return RmeCustomer::class;
    }

    public function subtitle(): string
    {
        return 'De nummers waarop de meetmiddelen van deze klant in RME staan.';
    }

    public function fields(Model $record): array
    {
        $row = $this->row($record);

        return [
            ModuleField::text('ki_number', 'KI-nummer', $row?->ki_number)
                ->help('Voor WEBREB. Twee letters, twee cijfers, een letter en twee cijfers, zoals AB12C34.'),
            ModuleField::text('company_number', 'Bedrijfsnummer (RDW)', $row?->company_number)
                ->help('Voor de RME-API. Vijf cijfers.'),
        ];
    }

    public function rules(Model $record): array
    {
        return [
            'ki_number' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}[0-9]{2}[A-Z][0-9]{2}$/'],
            'company_number' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{5}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'ki_number.regex' => 'Een KI-nummer is twee letters, twee cijfers, een letter en twee cijfers, zoals AB12C34.',
            'company_number.regex' => 'Een bedrijfsnummer van de RDW is vijf cijfers.',
        ];
    }

    public function prepare(array $input): array
    {
        foreach (self::FIELDS as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = strtoupper(str_replace(' ', '', $input[$field]));
            }
        }

        return $input;
    }

    public function save(Model $record, array $values): void
    {
        $row = $this->rowOrNew($record)->fill($values);

        $this->saveOrRemove($row, blank($row->ki_number) && blank($row->company_number));
    }
}

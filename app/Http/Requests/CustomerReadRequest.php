<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SortsList;
use App\Models\Customer;
use App\Support\ListSort;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * Customer read (index & show) request.
 *
 * @mixin Request
 *
 * @method array validated()
 * @method mixed input(string $key = null, $default = null)
 * @method bool has(string $key)
 * @method bool filled(string $key)
 * @method mixed get(string $key, $default = null)
 * @method array all($keys = null)
 * @method mixed query(string $key = null, $default = null)
 *
 * @property-read string|null $search Optional search term for index.
 */
class CustomerReadRequest extends FormRequest
{
    use SortsList;

    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer
            ? $this->user()->can('view', $customer)
            : $this->user()->can('viewAny', Customer::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            ...$this->sortRules(),
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'name' => 'name',
            'city' => 'city',
            'phone' => 'phone',
            'open_tickets' => ListSort::selected('open_tickets_count'),
            'pending_tickets' => ListSort::selected('pending_tickets_count'),
            'closed_tickets' => ListSort::selected('closed_tickets_count'),
        ];
    }
}

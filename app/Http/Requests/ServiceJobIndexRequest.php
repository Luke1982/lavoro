<?php

namespace App\Http\Requests;

use App\Enums\ServiceJobOutcomes;
use App\Http\Requests\Concerns\SortsList;
use App\Models\ServiceJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Periodieke controles: every keuring this person may read, filtered on its
 * state, outcome, product type and readings outside their maximum fault.
 *
 * @method \App\Models\User user($guard = null)
 */
class ServiceJobIndexRequest extends FormRequest
{
    use SortsList;

    public const STATES = ['open', 'done'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', ServiceJob::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'state' => ['sometimes', 'nullable', Rule::in(self::STATES)],
            'outcome' => ['sometimes', 'nullable', Rule::in(array_map(fn (ServiceJobOutcomes $outcome) => $outcome->name, ServiceJobOutcomes::cases()))],
            'productType' => ['sometimes', 'nullable', 'integer', 'exists:product_types,id'],
            'onlyFaults' => ['sometimes', 'nullable', 'boolean'],
            'perPage' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            ...$this->sortRules(),
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'machine' => 'asset.product.model',
            'customer' => 'serviceOrder.customer.name',
            'service_order' => 'service_order_id',
            'completed_on' => 'completed_on',
            'outcome' => 'outcome',
        ];
    }
}

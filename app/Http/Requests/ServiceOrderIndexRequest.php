<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SortsList;
use App\Models\Event;
use App\Models\ServiceOrder;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

class ServiceOrderIndexRequest extends FormRequest
{
    use SortsList;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', ServiceOrder::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'onlyStage' => ['sometimes', 'nullable', 'string'],
            'onlyNeedsClosing' => ['sometimes', 'nullable', 'boolean'],
            'perPage' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            ...$this->sortRules(),
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'customer' => 'customer.name',
            'order_date' => 'order_date',
            'description' => 'description',
            'stage' => 'serviceOrderStage.order',
            'invoice' => 'external_invoice_no',
            'sent' => fn (Builder $query, string $direction) => $query
                ->orderBy('service_orders.sent_to_administration', $direction)
                ->orderBy('service_orders.sent_to_customer', $direction),
            'planned' => ListSort::value(fn () => Event::query()
                ->selectRaw('min(events.start)')
                ->join('eventables', 'eventables.event_id', '=', 'events.id')
                ->where('eventables.eventable_type', ServiceOrder::class)
                ->whereColumn('eventables.eventable_id', 'service_orders.id')),
        ];
    }
}

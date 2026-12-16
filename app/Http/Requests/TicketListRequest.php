<?php

namespace App\Http\Requests;

use App\Enums\TicketPriorities;
use App\Enums\TicketStatusses;
use App\Http\Requests\Concerns\SortsList;
use App\Models\Ticket;
use App\Support\ListSort;
use Illuminate\Foundation\Http\FormRequest;

class TicketListRequest extends FormRequest
{
    use SortsList;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('list', Ticket::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'statuses' => ['sometimes', 'nullable', 'string'],
            'priorities' => ['sometimes', 'nullable', 'string'],
            'status_code_search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'closed_by_ids' => ['sometimes', 'nullable', 'string'],
            ...$this->sortRules(),
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'subject' => 'subject',
            'product' => 'asset.product.model',
            'type' => 'asset.product.productType.name',
            'serial' => 'asset.serial_number',
            'customer' => 'asset.customer.name',
            'priority' => ListSort::inCaseOrder('priority', TicketPriorities::class),
            'status' => ListSort::inCaseOrder('status', TicketStatusses::class),
        ];
    }
}

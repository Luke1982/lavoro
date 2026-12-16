<?php

namespace App\Http\Requests;

use App\Enums\TicketPriorities;
use App\Enums\TicketStatusses;
use App\Http\Requests\Concerns\EditsFieldsInBulk;
use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Changes the status or priority of a selection of storingen, each with its own right. */
class TicketBulkUpdateRequest extends FormRequest
{
    use EditsFieldsInBulk;

    public function authorize(): bool
    {
        return $this->allowedBulkFieldRules() !== [] && $this->seesTheSelection();
    }

    public function rules(): array
    {
        return $this->bulkRules();
    }

    public function messages(): array
    {
        return [
            ...$this->bulkMessages('storingen'),
            'status.required' => 'Kies een status.',
            'priority.required' => 'Kies een prioriteit.',
        ];
    }

    protected function bulkModel(): string
    {
        return Ticket::class;
    }

    protected function bulkFieldRules(): array
    {
        return [
            'status' => $this->user()->can('changeStatus', Ticket::class)
                ? ['sometimes', 'required', Rule::enum(TicketStatusses::class)]
                : null,
            'priority' => $this->user()->can('alterPriority', Ticket::class)
                ? ['sometimes', 'required', Rule::enum(TicketPriorities::class)]
                : null,
        ];
    }
}

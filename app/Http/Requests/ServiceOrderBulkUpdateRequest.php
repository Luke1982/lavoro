<?php

namespace App\Http\Requests;

use App\Enums\ServiceOrderTypes;
use App\Http\Requests\Concerns\EditsFieldsInBulk;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Changes a selection of werkbonnen together. Only the fields sent change, and
 * a field sent empty is emptied on every werkbon. Fields are written in this
 * request, so a selection that changes any is bounded; a fase move alone goes
 * to the queue past a few dozen and is not.
 */
class ServiceOrderBulkUpdateRequest extends FormRequest
{
    use EditsFieldsInBulk;

    public function authorize(): bool
    {
        return $this->user()->can('update', ServiceOrder::class)
            && $this->seesTheSelection();
    }

    public function rules(): array
    {
        return [
            ...$this->bulkRules(),
            ...($this->sentBulkFields() === [] ? ['service_order_ids' => ['required', 'array', 'min:1']] : []),
            'service_order_stage_id' => ['sometimes', 'required', 'integer', 'exists:service_order_stages,id'],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->bulkMessages('werkbonnen'),
            'service_order_stage_id.required' => 'Kies een fase.',
            'type.required' => 'Kies een type.',
            'order_date.date' => 'Datum opdracht moet een geldige datum zijn.',
        ];
    }

    protected function bulkModel(): string
    {
        return ServiceOrder::class;
    }

    protected function changesSomething(): bool
    {
        return $this->has('service_order_stage_id') || $this->sentBulkFields() !== [];
    }

    /**
     * The fields this person may change on a werkbon, with their rules. The fase is
     * not one of them: it moves by its own rules.
     */
    protected function bulkFieldRules(): array
    {
        return [
            'external_invoice_no' => ['sometimes', 'nullable', 'string', 'max:255'],
            'external_purchaseorder_no' => ['sometimes', 'nullable', 'string', 'max:255'],
            'order_date' => ['sometimes', 'nullable', 'date'],
            'type' => $this->user()->can('changeType', ServiceOrder::class)
                ? ['sometimes', 'required', Rule::enum(ServiceOrderTypes::class)]
                : null,
            'financial_comments' => $this->user()->can('seeFinancials', ServiceOrder::class)
                ? ['sometimes', 'nullable', 'string']
                : null,
        ];
    }
}

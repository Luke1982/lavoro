<?php

namespace App\Http\Requests;

use App\Enums\ServiceOrderTypes;
use App\Http\Requests\Concerns\LimitsBulkSelection;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Changes a selection of werkbonnen together. Only the fields sent change, and
 * a field sent empty is emptied on every werkbon. Fields are written in this
 * request, so a selection that changes any is bounded; a fase move alone goes
 * to the queue past a few dozen and is not.
 */
class ServiceOrderBulkUpdateRequest extends FormRequest
{
    use LimitsBulkSelection;

    public function authorize(): bool
    {
        return $this->user()->can('update', ServiceOrder::class)
            && $this->seesEverySelected(ServiceOrder::class, 'service_order_ids');
    }

    public function rules(): array
    {
        return [
            'service_order_ids' => $this->sentFields() === []
                ? ['required', 'array', 'min:1']
                : $this->bulkSelectionRules(),
            'service_order_ids.*' => ['integer', 'exists:service_orders,id'],
            'service_order_stage_id' => ['sometimes', 'required', 'integer', 'exists:service_order_stages,id'],
            ...$this->fieldRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (!$this->has('service_order_stage_id') && $this->sentFields() === []) {
                $validator->errors()->add('service_order_ids', 'Vink minstens één veld aan om te wijzigen.');
            }
        });
    }

    /**
     * The werkbon fields this request changes. The fase is not one of them: it
     * moves by its own rules.
     *
     * @return array<string, mixed>
     */
    public function fields(): array
    {
        return $this->safe()->only(array_keys($this->fieldRules()));
    }

    public function messages(): array
    {
        return [
            ...$this->bulkSelectionMessages('service_order_ids', 'werkbonnen', 'bijwerken'),
            'service_order_stage_id.required' => 'Kies een fase.',
            'type.required' => 'Kies een type.',
            'order_date.date' => 'Datum opdracht moet een geldige datum zijn.',
        ];
    }

    /**
     * The fields this person may change on a werkbon, with their rules.
     *
     * @return array<string, array<int, mixed>>
     */
    private function fieldRules(): array
    {
        return array_filter([
            'external_invoice_no' => ['sometimes', 'nullable', 'string', 'max:255'],
            'external_purchaseorder_no' => ['sometimes', 'nullable', 'string', 'max:255'],
            'order_date' => ['sometimes', 'nullable', 'date'],
            'type' => $this->user()->can('changeType', ServiceOrder::class)
                ? ['sometimes', 'required', Rule::enum(ServiceOrderTypes::class)]
                : null,
            'financial_comments' => $this->user()->can('seeFinancials', ServiceOrder::class)
                ? ['sometimes', 'nullable', 'string']
                : null,
        ]);
    }

    /** @return array<int, string> */
    private function sentFields(): array
    {
        return array_keys(array_intersect_key($this->fieldRules(), $this->all()));
    }
}

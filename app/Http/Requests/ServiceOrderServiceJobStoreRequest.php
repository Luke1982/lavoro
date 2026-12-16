<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\LimitsBulkSelection;
use App\Models\Asset;
use App\Models\ServiceJob;
use App\Models\ServiceOrder;
use App\Rules\LocationOfCustomer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Keuringen for many machines of the werkbon's customer at once: the machines
 * picked in the werkbon's machine selector (asset_ids), or else all of them or
 * those at one of the customer's locations (location_id, null for all). Only on
 * a werkbon this person may open, and only machines this person may open.
 */
class ServiceOrderServiceJobStoreRequest extends FormRequest
{
    use LimitsBulkSelection;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', ServiceJob::class)
            && $this->user()->can('view', $this->route('serviceorder'));
    }

    public function rules(): array
    {
        return [
            'asset_ids' => ['sometimes', ...$this->bulkSelectionRules()],
            'asset_ids.*' => ['integer'],
            'location_id' => [
                'exclude_with:asset_ids',
                'present',
                'nullable',
                'integer',
                new LocationOfCustomer($this->route('serviceorder')->customer_id),
            ],
        ];
    }

    /**
     * Every machine picked still exists, belongs to the werkbon's customer and is
     * one this person may open. Checked once the ids themselves are sound.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (!$this->has('asset_ids') || $validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var ServiceOrder $order */
                $order = $this->route('serviceorder');
                $ids = array_unique($this->input('asset_ids'));
                $machines = Asset::with('parentAsset')->whereKey($ids)->get();

                $foreign = $machines->contains(fn (Asset $machine) => !$order->isForTheCustomerOf($machine));

                $problem = match (true) {
                    $machines->count() !== count($ids) => 'Een van deze machines bestaat niet meer.',
                    $foreign => 'Een van deze machines hoort bij een andere klant dan werkbon ' . $order->number . '.',
                    !$this->seesEverySelected(Asset::class, 'asset_ids') => 'Een van deze machines kun je niet openen.',
                    default => null,
                };

                if ($problem !== null) {
                    $validator->errors()->add('asset_ids', $problem);
                }
            },
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'asset_ids.min' => 'Kies minstens één machine.',
            ...$this->bulkSelectionMessages('asset_ids', 'machines', 'keuren'),
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SortsList;
use App\Models\MaintenanceContract;
use Illuminate\Foundation\Http\FormRequest;

class MaintenanceContractReadRequest extends FormRequest
{
    use SortsList;

    public function authorize(): bool
    {
        $maintenancecontract = $this->route('maintenancecontract');

        return $maintenancecontract
            ? $this->user()->can('view', $maintenancecontract)
            : $this->user()->can('viewAny', MaintenanceContract::class);
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['sometimes', 'nullable', 'integer'],
            'onlyStatus' => ['sometimes', 'nullable', 'string', 'in:toekomstig,actief,verlopen,geannuleerd'],
            ...$this->sortRules(),
        ];
    }

    /** The price sorts only for whoever sees it, or the order would give it away. */
    protected function sortColumns(): array
    {
        return array_filter([
            'customer' => 'customer.name',
            'title' => 'title',
            'period' => 'start_date',
            'price' => $this->user()->can('seeFinancials', MaintenanceContract::class) ? 'price' : null,
        ]);
    }
}

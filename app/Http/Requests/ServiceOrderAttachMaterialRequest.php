<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\BooksForATicket;
use App\Http\Requests\Concerns\ResolvesMateriableOwner;
use App\Http\Requests\Concerns\ValidatesMaterialQuantity;
use Illuminate\Foundation\Http\FormRequest;

class ServiceOrderAttachMaterialRequest extends FormRequest
{
    use BooksForATicket;
    use ResolvesMateriableOwner;
    use ValidatesMaterialQuantity;

    public function authorize(): bool
    {
        return $this->authorizeMateriable('attachMaterial');
    }

    /** A material from the catalogue is voorzien unless said otherwise. */
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['unforseen' => false]);
    }

    public function rules(): array
    {
        return [
            'quantity' => $this->materialQuantityRule($this->route('material')),
            'material_unit_id' => $this->materialUnitRule($this->route('material')),
            'unforseen' => 'sometimes|boolean',
            ...$this->ticketContextRules(),
        ];
    }

    public function messages(): array
    {
        return [...$this->materialQuantityMessages(), ...$this->ticketContextMessages()];
    }
}

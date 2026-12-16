<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ResolvesMateriableOwner;
use App\Http\Requests\Concerns\ValidatesMaterialQuantity;
use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;

class ServiceOrderUpdateMateriableRequest extends FormRequest
{
    use ResolvesMateriableOwner;
    use ValidatesMaterialQuantity;

    public function authorize(): bool
    {
        return $this->authorizeMateriable('updateMateriable');
    }

    public function rules(): array
    {
        $owner = $this->materiableOwner();
        $materiable_id = $this->route('materiable_id');

        $material = null;
        if ($owner && $materiable_id) {
            $record = $owner->materials()
                ->newPivotQuery()
                ->where('materiables.id', $materiable_id)
                ->first();
            if ($record) {
                $material = Material::find($record->material_id);
            }
        }

        return [
            'quantity' => $this->materialQuantityRule($material, 'sometimes'),
            'unforseen' => 'sometimes|boolean',
        ];
    }

    public function messages(): array
    {
        return $this->materialQuantityMessages();
    }
}

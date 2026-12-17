<?php

namespace App\Http\Requests;

use App\Models\MaterialUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A unit that a material can be booked in, beside its own, stays: taking it away
 * would leave lines counted in a unit nobody can name.
 */
class MaterialUsageUnitDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('delete', $this->route('materialusageunit'));
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $count = MaterialUnit::where('material_usage_unit_id', $this->route('materialusageunit')->id)->count();

            if ($count > 0) {
                $validator->errors()->add('unit', 'Deze eenheid is bij ' . $count . ' ' . ($count === 1 ? 'materiaal' : 'materialen')
                    . ' een extra eenheid. Haal hem daar eerst weg.');
            }
        }];
    }
}

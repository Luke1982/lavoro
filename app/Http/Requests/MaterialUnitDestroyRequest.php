<?php

namespace App\Http\Requests;

use App\Models\Material;
use App\Models\MaterialUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

/**
 * A unit that something is counted in stays: a booked line, a quote line or a
 * product's material in it would otherwise be read in the material's own unit,
 * twelve boxes as twelve pieces.
 */
class MaterialUnitDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Material::class);
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var MaterialUnit $unit */
            $unit = $this->route('unit');

            $in_use = collect(['materiables' => 'geboekt op werkbonnen', 'quote_lines' => 'op offertes', 'productables' => 'bij producten'])
                ->filter(fn (string $where, string $table) => DB::table($table)->where('material_unit_id', $unit->id)->exists());

            if ($in_use->isNotEmpty()) {
                $validator->errors()->add('unit', 'Deze eenheid is in gebruik (' . $in_use->join(', ', ' en ') . ') en kan niet weg.');
            }
        }];
    }
}

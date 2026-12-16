<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SortsList;
use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

/**
 * Material index & show authorization.
 *
 * @property-read string|null $search
 *
 * @method array validated()
 * @method mixed input(string $key = null, $default = null)
 * @method bool has(string $key)
 * @method bool filled(string $key)
 * @method mixed get(string $key, $default = null)
 * @method array all($keys = null)
 * @method mixed query(string $key = null, $default = null)
 *
 * @mixin Request
 */
class MaterialReadRequest extends FormRequest
{
    use SortsList;

    public function authorize(): bool
    {
        $material = $this->route('material');

        return $material instanceof Material
            ? $this->user()->can('view', $material)
            : $this->user()->can('viewAny', Material::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            ...$this->sortRules(),
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'name' => 'name',
            'code' => 'code',
            'price' => 'price',
            'divisable' => 'divisable',
            'active' => 'is_active',
            'category' => 'category.name',
            'unit' => 'usageUnit.name',
        ];
    }
}

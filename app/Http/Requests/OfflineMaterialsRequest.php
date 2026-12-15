<?php

namespace App\Http\Requests;

use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;

class OfflineMaterialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', Material::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['since' => 'nullable|date'];
    }
}

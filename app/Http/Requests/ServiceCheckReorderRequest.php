<?php

namespace App\Http\Requests;

use App\Models\ServiceCheck;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Dragging keurpunten into a new order, and into a group: the list as it now
 * stands in the group it was dropped in.
 */
class ServiceCheckReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', ServiceCheck::class);
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct', 'exists:service_checks,id'],
            'service_check_group_id' => ['present', 'nullable', 'integer', 'exists:service_check_groups,id'],
        ];
    }
}

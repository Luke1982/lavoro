<?php

namespace App\Http\Requests\Dashboard;

use App\Models\DashboardLayout;
use Illuminate\Foundation\Http\FormRequest;

/** Back to the standard dashboard: one's own arrangement is forgotten. */
class DashboardLayoutResetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', DashboardLayout::class);
    }

    public function rules(): array
    {
        return [];
    }
}

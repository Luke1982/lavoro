<?php

namespace App\Http\Requests\Admin;

use App\Domain\ServiceOrders\ClosingMinimums;
use Illuminate\Foundation\Http\FormRequest;

/** How many photos and remarks a werkbon needs, on each side, before it closes. */
class UpdateServiceOrderMinimumsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return array_map(fn () => ['required', 'integer', 'min:0', 'max:50'], ClosingMinimums::COUNTED);
    }

    public function attributes(): array
    {
        return array_map(fn (array $counted) => $counted['many'], ClosingMinimums::COUNTED);
    }
}

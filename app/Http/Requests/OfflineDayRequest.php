<?php

namespace App\Http\Requests;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;

class OfflineDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('downloadOwnDay', Event::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}

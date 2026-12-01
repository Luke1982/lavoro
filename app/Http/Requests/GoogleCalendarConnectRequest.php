<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GoogleCalendarConnectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('google_calendar.connect');
    }

    public function rules(): array
    {
        return [];
    }
}

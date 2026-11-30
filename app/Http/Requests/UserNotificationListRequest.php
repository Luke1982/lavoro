<?php

namespace App\Http\Requests;

use App\Enums\UserNotificationType;
use App\Models\UserNotification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserNotificationListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', UserNotification::class);
    }

    public function rules(): array
    {
        return [
            'unread' => ['sometimes', 'boolean'],
            'important' => ['sometimes', 'boolean'],
            'type' => ['sometimes', 'nullable', 'string', Rule::in(array_column(UserNotificationType::cases(), 'value'))],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}

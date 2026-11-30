<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\LimitsBulkSelection;
use App\Models\UserNotification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Marking several of one's own notifications as read: the same right as marking
 * all of them. Somebody else's is not in your list, so it is refused as a choice
 * that does not exist rather than as one you may not make.
 *
 * @method \App\Models\User user()
 */
class UserNotificationBulkAcknowledgeRequest extends FormRequest
{
    use LimitsBulkSelection;

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', UserNotification::class);
    }

    public function rules(): array
    {
        return [
            'ids' => $this->bulkSelectionRules(),
            'ids.*' => ['integer', Rule::exists('user_notifications', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    public function messages(): array
    {
        return $this->bulkSelectionMessages('ids', 'meldingen', 'als gelezen markeren');
    }
}

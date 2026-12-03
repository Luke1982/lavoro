<?php

namespace App\Http\Requests;

use App\Domain\ServiceOrders\Crew;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class ServiceOrderLeadUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('chooseLead', $this->route('serviceorder'));
    }

    /** Empty clears the lead; otherwise only a monteur planned on this werkbon can carry it. */
    public function rules(): array
    {
        return [
            'user_id' => ['present', 'nullable', 'bail', 'integer', function (string $attribute, mixed $value, Closure $fail) {
                if (!app(Crew::class)->includes($this->route('serviceorder'), (int) $value)) {
                    $fail('Alleen een monteur die op deze werkbon ingepland is, kan hoofdverantwoordelijke zijn.');
                }
            }],
        ];
    }

    public function lead(): ?User
    {
        $user_id = $this->validated('user_id');

        return $user_id === null ? null : User::findOrFail($user_id);
    }
}

<?php

namespace App\Http\Requests;

use App\Models\UserUnavailability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserUnavailabilityStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [UserUnavailability::class, $this->route('user')]);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:recurring,holiday'],
            'label' => ['nullable', 'string', 'max:255'],
            'day_of_week' => ['required_if:type,recurring', 'nullable', 'integer', 'between:0,6'],
            'start_time' => ['required_if:type,recurring', 'required_with:end_time', 'nullable', 'date_format:H:i'],
            'end_time' => [
                'required_if:type,recurring',
                'required_with:start_time',
                'nullable',
                'date_format:H:i',
                Rule::when($this->filled('start_time'), ['after:start_time']),
            ],
            'repeat' => ['required_if:type,recurring', 'nullable', 'in:weekly,biweekly'],
            'reference_date' => ['required_if:repeat,biweekly', 'nullable', 'date'],
            'date' => ['required_if:type,holiday', 'nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'label' => 'label',
            'day_of_week' => 'dag',
            'start_time' => 'begintijd',
            'end_time' => 'eindtijd',
            'reference_date' => 'eerste keer',
            'date' => 'datum',
            'end_date' => 'tot en met',
        ];
    }

    public function messages(): array
    {
        return [
            'day_of_week.required_if' => 'Kies een dag.',
            'start_time.required_if' => 'Vul een begintijd in.',
            'end_time.required_if' => 'Vul een eindtijd in.',
            'reference_date.required_if' => 'Kies de eerste keer.',
            'date.required_if' => 'Kies een datum.',
            'start_time.required_with' => 'Vul ook een begintijd in.',
            'end_time.required_with' => 'Vul ook een eindtijd in.',
            'end_time.after' => 'Eindtijd moet later zijn dan de begintijd.',
            'end_date.after_or_equal' => 'Tot en met kan niet voor de eerste dag liggen.',
        ];
    }
}

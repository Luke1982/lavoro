<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SortsList;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;

class ContactReadRequest extends FormRequest
{
    use SortsList;

    public function authorize(): bool
    {
        $contact = $this->route('contact');

        return $contact
            ? $this->user()->can('view', $contact)
            : $this->user()->can('viewAny', Contact::class);
    }

    public function rules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            ...$this->sortRules(),
        ];
    }

    protected function sortColumns(): array
    {
        return [
            'name' => fn (Builder $query, string $direction) => $query
                ->orderBy('contacts.last_name', $direction)
                ->orderBy('contacts.first_name', $direction),
            'email' => 'email',
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesStandardEmails;
use App\Models\StandardEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Validator;

class StandardEmailUpdateRequest extends FormRequest
{
    use ValidatesStandardEmails;

    public function authorize(): bool
    {
        return Auth::user()->can('manage', StandardEmail::class);
    }

    public function rules(): array
    {
        return $this->standardEmailRules();
    }

    public function messages(): array
    {
        return $this->standardEmailMessages();
    }

    public function attributes(): array
    {
        return $this->standardEmailAttributes();
    }

    /**
     * Taking an attachment off that no other record carries deletes it, so it
     * asks the right to delete documents.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || !$this->safe()->has('document_ids')) {
                return;
            }

            if (!$this->route('standard_email')->mayLetGoOfAttachments($this->user(), $this->validated('document_ids') ?? [])) {
                $validator->errors()->add('document_ids', 'Een bijlage die bij geen andere standaard e-mail staat, wordt verwijderd als je hem weghaalt, en je mag geen documenten verwijderen.');
            }
        }];
    }
}

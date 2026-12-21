<?php

namespace App\Http\Requests;

use App\Models\StandardEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Validator;

class StandardEmailDestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()->can('manage', StandardEmail::class);
    }

    public function rules(): array
    {
        return [];
    }

    /**
     * Its attachments that no other record carries go with it, so deleting it
     * asks the right to delete documents.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if (!$this->route('standard_email')->mayLetGoOfAttachments($this->user(), [])) {
                $validator->errors()->add('standard_email', 'Deze standaard e-mail heeft bijlagen die bij geen andere standaard e-mail staan. Die worden met hem verwijderd, en je mag geen documenten verwijderen.');
            }
        }];
    }
}

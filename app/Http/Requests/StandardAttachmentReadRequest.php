<?php

namespace App\Http\Requests;

use App\Models\StandardEmail;
use Illuminate\Foundation\Http\FormRequest;

/** The files on standard e-mails are listed for whoever manages standard e-mails. */
class StandardAttachmentReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('viewAny', StandardEmail::class);
    }

    public function rules(): array
    {
        return [];
    }
}

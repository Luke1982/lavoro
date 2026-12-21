<?php

namespace App\Http\Requests\Concerns;

use App\Enums\EventTrigger;
use App\Enums\StandardEmailTriggerType;
use App\Http\Requests\DocumentStoreRequest;
use App\Models\Document;
use App\Models\StandardEmail;
use App\Rules\WithinStorageQuota;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What a standard e-mail holds, the same on creating and on editing it. Its
 * attachments are documents: picked from the files the standard e-mails carry,
 * by whoever may see documents, and uploaded with it, by whoever may upload
 * them. Ten megabytes a file, because it goes out with an e-mail. The picked
 * ones are ignored for whoever may not see documents, so their save leaves the
 * attachments as they are; null means none. A save without files asks no room
 * in the storage.
 *
 * @mixin FormRequest
 */
trait ValidatesStandardEmails
{
    /** @return array<string, mixed> */
    protected function standardEmailRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'subject' => 'required|string|max:255',
            'body' => 'required|string',
            'triggers' => 'nullable|array',
            'triggers.*.trigger' => [
                'required_with:triggers', 'string', Rule::in(array_column(EventTrigger::cases(), 'name')),
            ],
            'triggers.*.trigger_type' => [
                'required_with:triggers', 'string', Rule::in(array_column(StandardEmailTriggerType::cases(), 'name')),
            ],
            'document_ids' => [Rule::excludeIf(fn () => $this->user()->cannot('viewAny', Document::class)), 'nullable', 'array'],
            'document_ids.*' => ['integer', Rule::exists('documentables', 'document_id')
                ->where('documentable_type', StandardEmail::class)
                ->where(fn ($links) => $links->whereIn('documentable_id', StandardEmail::query()->select('id')))],
            'files' => [
                Rule::excludeIf(fn () => !$this->hasFile('files')),
                Rule::prohibitedIf(fn () => $this->user()->cannot('create', Document::class)),
                'array',
                new WithinStorageQuota,
            ],
            'files.*' => ['file', 'mimes:' . DocumentStoreRequest::ALLOWED_MIMES, 'max:10240'],
        ];
    }

    /** @return array<string, string> */
    protected function standardEmailMessages(): array
    {
        return [
            'document_ids.*.exists' => 'Deze bijlage staat niet (meer) bij een standaard e-mail.',
            'files.prohibited' => 'Je mag geen documenten uploaden, en dus ook geen bijlagen.',
            'files.*.max' => 'Een bijlage mag hoogstens 10 MB zijn: hij gaat mee met een e-mail.',
        ];
    }

    /** @return array<string, string> */
    protected function standardEmailAttributes(): array
    {
        return [
            'files.*' => 'bijlage',
        ];
    }
}

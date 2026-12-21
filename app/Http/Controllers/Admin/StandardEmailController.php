<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Documents\AttachDocumentAction;
use App\Enums\EventTrigger;
use App\Enums\StandardEmailTriggerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StandardEmailDestroyRequest;
use App\Http\Requests\StandardEmailReadRequest;
use App\Http\Requests\StandardEmailStoreRequest;
use App\Http\Requests\StandardEmailUpdateRequest;
use App\Models\Document;
use App\Models\StandardEmail;
use App\Models\User;
use App\Services\StandardEmailRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StandardEmailController extends Controller
{
    public function index(StandardEmailReadRequest $request): Response
    {
        $user = $request->user();

        return Inertia::render('Admin/StandardEmails/IndexPage', [
            'standardEmails' => StandardEmail::with([
                'triggers',
                'documents' => fn ($documents) => $documents->visibleTo($user)->select('documents.id'),
            ])->orderBy('name')->get(),
            'attachmentOptions' => self::attachmentOptions($user),
            'eventTriggers' => EventTrigger::comboBoxArray(),
            'triggerTypes' => StandardEmailTriggerType::comboBoxArray(),
            'placeholders' => StandardEmailRenderer::placeholders(),
        ]);
    }

    public function store(StandardEmailStoreRequest $request, AttachDocumentAction $attach): RedirectResponse
    {
        DB::transaction(function () use ($request, $attach) {
            $standard_email = StandardEmail::create($request->safe()->only(['name', 'subject', 'body']));
            $this->saveTriggersAndAttachments($request, $standard_email, $attach);
        });

        return redirect()->back()->with('success', 'Standaard e-mail aangemaakt.');
    }

    public function update(StandardEmailUpdateRequest $request, StandardEmail $standard_email, AttachDocumentAction $attach): RedirectResponse
    {
        DB::transaction(function () use ($request, $standard_email, $attach) {
            $standard_email->update($request->safe()->only(['name', 'subject', 'body']));
            $this->saveTriggersAndAttachments($request, $standard_email, $attach);
        });

        return redirect()->back()->with('success', 'Standaard e-mail bijgewerkt.');
    }

    public function destroy(StandardEmailDestroyRequest $request, StandardEmail $standard_email): RedirectResponse
    {
        DB::transaction(fn () => $standard_email->delete());

        return redirect()->back()->with('success', 'Standaard e-mail verwijderd.');
    }

    /** @return array<int, array{id: int, name: string}> */
    private static function attachmentOptions(User $user): array
    {
        return StandardEmail::attachmentsVisibleTo($user)
            ->get(['id', 'name', 'title'])
            ->map(fn (Document $document) => ['id' => $document->id, 'name' => $document->displayName()])
            ->all();
    }

    /**
     * What the form holds beside the e-mail's own fields: the moments it goes
     * out on, the attachments picked and the files uploaded with it. The
     * attachments stay as they are when the request holds none: for whoever may
     * not see documents they are left out (ValidatesStandardEmails).
     */
    private function saveTriggersAndAttachments(
        StandardEmailStoreRequest|StandardEmailUpdateRequest $request,
        StandardEmail $standard_email,
        AttachDocumentAction $attach,
    ): void {
        $standard_email->replaceTriggers($request->validated('triggers') ?? []);

        if ($request->safe()->has('document_ids')) {
            $standard_email->syncDocuments($request->validated('document_ids') ?? []);
        }

        if ($request->hasFile('files')) {
            $attach->executeMany($standard_email, $request->file('files'), null, $request->user()->id);
        }
    }
}

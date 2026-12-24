<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StandardAttachmentReadRequest;
use App\Models\Document;
use App\Models\StandardEmail;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Standaard bijlagen: the files of standard e-mails, each with the e-mails it is
 * on, or none (Document::scopeLooseStandardAttachments). A file is uploaded on a
 * standard e-mail and can be picked on others; it is a document of those
 * e-mails, renamed and deleted here as any document.
 */
class StandardAttachmentController extends Controller
{
    public function index(StandardAttachmentReadRequest $request): Response
    {
        return Inertia::render('Admin/StandardAttachments/IndexPage', [
            'attachments' => StandardEmail::attachmentsVisibleTo($request->user())
                ->with('standardEmails:id,name')
                ->get(['id', 'name', 'title', 'size'])
                ->map(fn (Document $document) => [
                    ...$document->only(['id', 'title', 'name', 'size']),
                    'standard_emails' => $document->standardEmails
                        ->map(fn (StandardEmail $standard_email) => $standard_email->only(['id', 'name']))
                        ->values(),
                ]),
        ]);
    }
}

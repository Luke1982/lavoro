<?php

namespace App\Actions\Documents;

use App\Domain\Signals\Attachments\DocumentRemoved;
use App\Domain\Signals\Signals;
use App\Models\Document;
use Illuminate\Database\Eloquent\Model;

/**
 * Deletes a document and tells every record it hung off, in one entry; its file
 * goes once that has committed (DeleteDocumentFile). A document that was just
 * taken off its last record is told on that record, so its timeline says the
 * file is gone. One that hangs off nothing is told on itself, so that its file
 * still goes, and that writes no entry.
 *
 * Shared by the delete on the screen, the bulk delete, and a standard e-mail
 * that lets go of an attachment no other standard e-mail holds.
 */
class RemoveDocumentAction
{
    public function execute(Document $document, ?Model $taken_off_from = null): void
    {
        $also_on = $document->attachedRecords() ?: [$taken_off_from ?? $document];
        $record = array_shift($also_on);

        $document->delete();

        Signals::dispatch(new DocumentRemoved($record, $document->id, $document->name, $document->path, $also_on));
    }
}

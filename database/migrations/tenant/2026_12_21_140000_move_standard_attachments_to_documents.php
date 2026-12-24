<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mime\MimeTypes;

/**
 * A file that goes along with standard e-mails is a document of those e-mails,
 * linked through documentables, and not a row of a table of its own with a link
 * table of its own. Its title is the name it had, its file stays where it is.
 * The right to manage standard attachments goes: whoever manages standard
 * e-mails uploads, picks and deletes these files as far as their rights on
 * documents allow.
 *
 * A removed attachment had already lost its file, so it does not move, and
 * neither does a link to a deleted standard e-mail: a deleted e-mail lets go of
 * its attachments now. One on no standard e-mail moves as a document on no
 * record, file and all: Standaard bijlagen shows it as on no e-mail
 * (Document::scopeLooseStandardAttachments), and going back makes it an
 * attachment again. The old attachments' own history stays in the activity
 * table, but no timeline shows it any more.
 */
return new class extends Migration
{
    private const STANDARD_EMAIL = 'App\\Models\\StandardEmail';

    private const FOLDER = 'uploaded/standardattachments/';

    public function up(): void
    {
        $document_ids = [];

        foreach (DB::table('standard_attachments')->whereNull('deleted_at')->orderBy('id')->get() as $attachment) {
            $document_ids[$attachment->id] = DB::table('documents')->insertGetId([
                'name' => $attachment->original_filename,
                'title' => $attachment->name,
                'path' => $attachment->path,
                'size' => $attachment->size,
                'created_at' => $attachment->created_at,
                'updated_at' => $attachment->updated_at,
            ]);
        }

        $live_links = DB::table('standard_email_standard_attachment')
            ->whereIn('standard_email_id', DB::table('standard_emails')->whereNull('deleted_at')->select('id'))
            ->orderBy('id')
            ->get();

        foreach ($live_links as $link) {
            if (isset($document_ids[$link->standard_attachment_id])) {
                DB::table('documentables')->insert([
                    'document_id' => $document_ids[$link->standard_attachment_id],
                    'documentable_type' => self::STANDARD_EMAIL,
                    'documentable_id' => $link->standard_email_id,
                    'created_at' => $link->created_at,
                    'updated_at' => $link->updated_at,
                ]);
            }
        }

        Schema::drop('standard_email_standard_attachment');
        Schema::drop('standard_attachments');

        DB::table('permissions')->where('name', 'standardattachment.manage')->delete();
    }

    public function down(): void
    {
        Schema::create('standard_attachments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('path');
            $table->string('original_filename');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('standard_email_standard_attachment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('standard_email_id')->constrained()->cascadeOnDelete();
            $table->foreignId('standard_attachment_id')
                ->constrained(indexName: 'sesa_standard_attachment_id_foreign')
                ->cascadeOnDelete();
            $table->timestamps();
        });

        DB::table('permissions')->insertOrIgnore([
            'name' => 'standardattachment.manage',
            'label' => 'Mag standaard bijlagen beheren',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $links = fn ($query) => $query->from('documentables')->whereColumn('documentables.document_id', 'documents.id');
        $documents = DB::table('documents')
            ->whereExists(fn ($query) => $links($query)->where('documentable_type', self::STANDARD_EMAIL))
            ->orWhere(fn ($query) => $query->where('path', 'like', self::FOLDER . '%')->whereNotExists($links))
            ->orderBy('id')
            ->get();

        foreach ($documents as $document) {
            $attachment_id = DB::table('standard_attachments')->insertGetId([
                'name' => $document->title ?: $document->name,
                'path' => $document->path,
                'original_filename' => $document->name,
                'mime_type' => MimeTypes::getDefault()->getMimeTypes(pathinfo($document->name, PATHINFO_EXTENSION))[0] ?? 'application/octet-stream',
                'size' => $document->size ?? 0,
                'created_at' => $document->created_at,
                'updated_at' => $document->updated_at,
            ]);

            $on_emails = DB::table('documentables')
                ->where('document_id', $document->id)
                ->where('documentable_type', self::STANDARD_EMAIL)
                ->whereIn('documentable_id', DB::table('standard_emails')->select('id'))
                ->orderBy('id')
                ->get();

            foreach ($on_emails as $link) {
                DB::table('standard_email_standard_attachment')->insert([
                    'standard_email_id' => $link->documentable_id,
                    'standard_attachment_id' => $attachment_id,
                    'created_at' => $link->created_at,
                    'updated_at' => $link->updated_at,
                ]);
            }
        }

        DB::table('documentables')->whereIn('document_id', $documents->pluck('id'))->delete();
        DB::table('documents')->whereIn('id', $documents->pluck('id'))->delete();
    }
};

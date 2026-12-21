<?php

namespace App\Mail;

use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/** A standard e-mail as it goes out, with the documents it carries attached under their own file names. */
class StandardEmailMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /** @param  Collection<int, Document>  $documents */
    public function __construct(
        public string $rendered_subject,
        public string $rendered_body,
        public Collection $documents,
    ) {}

    public function build(): self
    {
        $mail = $this->subject($this->rendered_subject)
            ->view('emails.standard_email', ['body' => $this->rendered_body]);

        foreach ($this->documents as $document) {
            $mail->attach(Storage::disk('public')->path($document->path), ['as' => $document->name]);
        }

        return $mail;
    }
}

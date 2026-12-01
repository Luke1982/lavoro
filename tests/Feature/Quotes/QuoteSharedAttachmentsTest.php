<?php

namespace Tests\Feature\Quotes;

use App\Actions\Quotes\SendQuoteReminderAction;
use App\Actions\Shares\ShareRecordAction;
use App\Mail\AccessLinkMail;
use App\Models\Document;
use App\Models\Quote;
use App\Models\Share;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\AttachesPhotos;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\MakesQuotes;
use Tests\TestCase;

/**
 * Documents and photos on a quote reach the customer only when they are shared
 * with them: in the mail that sends the quote, in the reminder, and by name on
 * the customer's page. What is not shared never leaves, and what goes along is
 * decided only while the quote may still be changed, by someone who may change
 * both the quote and the file.
 */
class QuoteSharedAttachmentsTest extends TestCase
{
    use AttachesPhotos;
    use CreatesAuthenticatedUsers;
    use MakesQuotes;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('public');
        Storage::fake('local');
        $this->signIn($this->admin());
    }

    public function test_only_what_is_shared_goes_with_the_mail_and_shows_on_the_customers_page(): void
    {
        $quote = $this->makeQuote();
        $this->addLine($quote);
        $drawing = $this->documentOn($quote, 'Tekening.pdf');
        $internal = $this->documentOn($quote, 'Inkoopprijzen leverancier.pdf');
        $photo = $this->photoOn($quote);

        $this->post("/documents/{$drawing->id}/share", ['shared' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->post("/images/{$photo->id}/share", ['shared' => true])->assertSessionHasNoErrors()->assertRedirect();
        $link = $this->sendQuote($quote);

        $this->assertSame(
            ['Offerte ' . $quote->number . ' versie 1.pdf', 'Tekening.pdf', 'Foto.jpg'],
            array_column(Mail::sent(AccessLinkMail::class)->last()->files, 'name'),
        );

        $this->signOut();
        $page = $this->get($link)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('attachments', ['Tekening.pdf', 'Foto.jpg']));
        $this->assertStringNotContainsString('Inkoopprijzen', $page->getContent());
        $this->assertStringNotContainsString($drawing->path, $page->getContent());
        $this->assertStringNotContainsString($internal->path, $page->getContent());
    }

    public function test_a_quote_with_nothing_shared_sends_only_the_quote(): void
    {
        $quote = $this->makeQuote();
        $this->addLine($quote);
        $this->documentOn($quote, 'Werktekening intern.pdf');
        $this->photoOn($quote);

        $this->sendQuote($quote);

        $this->assertSame(
            ['Offerte ' . $quote->number . ' versie 1.pdf'],
            array_column(Mail::sent(AccessLinkMail::class)->last()->files, 'name'),
        );
        $this->assertSame([], $quote->versions()->sole()->document()['attachments']);
    }

    public function test_the_reminder_sends_what_the_version_named_not_what_is_shared_now(): void
    {
        $quote = $this->makeQuote();
        $this->addLine($quote);
        $sent_along = $this->documentOn($quote, 'Tekening.pdf');
        $later = $this->documentOn($quote, 'Later toegevoegd.pdf');
        $this->post("/documents/{$sent_along->id}/share", ['shared' => true])->assertRedirect();
        $this->sendQuote($quote);
        app(ShareRecordAction::class)->execute($later, $quote, true);

        app(SendQuoteReminderAction::class)->execute($quote->versions()->sole());

        $this->assertSame(
            ['Offerte ' . $quote->number . ' versie 1.pdf', 'Tekening.pdf'],
            array_column(Mail::sent(AccessLinkMail::class)->last()->files, 'name'),
        );
    }

    public function test_a_document_removed_since_sending_is_left_out_of_the_reminder(): void
    {
        $quote = $this->makeQuote();
        $this->addLine($quote);
        $drawing = $this->documentOn($quote, 'Tekening.pdf');
        $this->post("/documents/{$drawing->id}/share", ['shared' => true])->assertRedirect();
        $this->sendQuote($quote);
        Storage::disk('public')->delete($drawing->path);
        $drawing->delete();

        app(SendQuoteReminderAction::class)->execute($quote->versions()->sole());

        $this->assertSame(
            ['Offerte ' . $quote->number . ' versie 1.pdf'],
            array_column(Mail::sent(AccessLinkMail::class)->last()->files, 'name'),
        );
    }

    public function test_what_goes_along_cannot_change_once_the_quote_is_sent(): void
    {
        $quote = $this->makeQuote();
        $this->addLine($quote);
        $drawing = $this->documentOn($quote, 'Tekening.pdf');
        $photo = $this->photoOn($quote);
        $this->sendQuote($quote);

        $this->postJson("/documents/{$drawing->id}/share", ['shared' => true])->assertForbidden();
        $this->postJson("/images/{$photo->id}/share", ['shared' => true])->assertForbidden();

        $this->assertSame(0, Share::count());
    }

    public function test_sharing_a_document_asks_the_right_to_change_the_quote_and_the_document(): void
    {
        $quote = $this->makeQuote();
        $drawing = $this->documentOn($quote, 'Tekening.pdf');

        $this->actingAs($this->userWithPermissions('quote.read', 'document.see', 'document.update'))
            ->postJson("/documents/{$drawing->id}/share", ['shared' => true])
            ->assertForbidden();
        $this->actingAs($this->userWithPermissions('quote.read', 'quote.update', 'document.see'))
            ->postJson("/documents/{$drawing->id}/share", ['shared' => true])
            ->assertForbidden();
        $this->assertFalse($drawing->isSharedFrom($quote));

        $this->actingAs($this->userWithPermissions('quote.read', 'quote.update', 'document.see', 'document.update'))
            ->post("/documents/{$drawing->id}/share", ['shared' => true])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertTrue($drawing->isSharedFrom($quote));
    }

    public function test_sharing_and_unsharing_are_told_once_on_the_quote_timeline(): void
    {
        $quote = $this->makeQuote();
        $drawing = $this->documentOn($quote, 'Tekening.pdf');

        $this->post("/documents/{$drawing->id}/share", ['shared' => true])->assertRedirect();
        $this->post("/documents/{$drawing->id}/share", ['shared' => true])->assertRedirect();
        $this->assertSame(1, $this->trailEntries($quote, 'Document "Tekening.pdf" gedeeld met de klant'));
        $this->assertSame(1, Share::count());

        $this->post("/documents/{$drawing->id}/share", ['shared' => false])->assertRedirect();
        $this->assertSame(1, $this->trailEntries($quote, 'Document "Tekening.pdf" niet meer gedeeld met de klant'));
        $this->assertFalse($drawing->isSharedFrom($quote));
    }

    public function test_a_quote_too_heavy_for_one_mail_is_not_sent(): void
    {
        config(['mail.max_attachments_mb' => 1]);
        $quote = $this->makeQuote();
        $this->addLine($quote);
        $manual = $this->documentOn($quote, 'Handleiding.pdf', str_repeat('x', 2 * 1024 * 1024));
        $this->post("/documents/{$manual->id}/share", ['shared' => true])->assertRedirect();

        $this->post("/quotes/{$quote->id}/send", ['to' => 'klant@example.nl', 'subject' => 'Offerte', 'body' => '<p>Hallo</p>'])
            ->assertSessionHas('error');

        Mail::assertNotSent(AccessLinkMail::class);
        $this->assertSame('Concept', $quote->fresh()->status);
        $this->assertSame(0, $quote->versions()->count());
    }

    private function documentOn(Quote $quote, string $name, string $content = '%PDF-1.4'): Document
    {
        $path = 'uploaded/quote/' . $quote->id . '/' . md5($name) . '.pdf';
        Storage::disk('public')->put($path, $content);
        $document = Document::create(['name' => $name, 'path' => $path]);
        $quote->documents()->attach($document->id);

        return $document;
    }
}

<?php

namespace Tests\Feature\Letterhead;

use App\Domain\Letterhead\Letterhead;
use App\Domain\Letterhead\LetterheadDefaults;
use App\Domain\Letterhead\LetterheadKind;
use App\Enums\ServiceJobOutcomes;
use App\Mail\AccessLinkMail;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Customer;
use App\Models\GeneralSetting;
use App\Models\LetterheadImage;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ServiceJob;
use App\Models\ServiceOrder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\ReadsPdfHtml;
use Tests\TestCase;

/**
 * The letterhead frames what goes out to a customer: every mail, the werkbon
 * PDF and the keuring PDF. Until one is designed they keep the header and
 * footer they always had, so an update changes nothing on paper; once saved,
 * it is what they are printed on, with the details of the document filled in.
 * Only whoever manages the standard mails designs it, its text is cleaned
 * before it can reach a customer, and its pictures are served by id through
 * /files, never by a storage path.
 */
class LetterheadTest extends TestCase
{
    use CreatesAuthenticatedUsers;
    use ReadsPdfHtml;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Company::main()->update(['name' => 'Koeltechniek Noord']);
    }

    public function test_the_werkbon_pdf_keeps_its_own_header_until_a_letterhead_is_designed(): void
    {
        $customer = Customer::factory()->create(['name' => 'Bakkerij de Korenschoof']);
        $order = ServiceOrder::factory()->create(['customer_id' => $customer->id]);

        $text = $this->textOf($this->renderedPdf('pdf.serviceorder', "/serviceorders/{$order->id}/export/pdf"));

        $this->assertStringContainsString('WERKBON ' . $order->id, $text);
        $this->assertStringContainsString('Bakkerij de Korenschoof', $text);
        $this->assertStringContainsString('Koeltechniek Noord', $text);
        $this->assertStringContainsString('algemene voorwaarden', $text);
    }

    public function test_the_keuring_pdf_keeps_its_own_header_until_a_letterhead_is_designed(): void
    {
        $customer = Customer::factory()->create(['name' => 'Garage Westerhof']);
        $job = $this->keuring($customer);

        $text = $this->textOf($this->renderedPdf('pdf.servicejob', "/servicejobs/{$job->id}/export/pdf"));

        $this->assertStringContainsString('Checklist periodieke inspectie', $text);
        $this->assertStringContainsString('Garage Westerhof', $text);
        $this->assertStringContainsString('Koeltechniek Noord', $text);
    }

    public function test_a_saved_letterhead_is_what_the_werkbon_and_keuring_are_printed_on(): void
    {
        $this->actingAs($this->admin());
        $customer = Customer::factory()->create();
        $order = ServiceOrder::factory()->create(['customer_id' => $customer->id]);
        $job = $this->keuring($customer);

        $this->put('/letterheads/serviceorder', ['layout' => $this->layoutWithFooter(LetterheadKind::serviceorder, '<p>Werkbon van {{company_name}}</p>')])
            ->assertSessionHasNoErrors();
        $this->put('/letterheads/servicejob', ['layout' => $this->layoutWithFooter(LetterheadKind::servicejob, '<p>Keuring door {{company_name}}</p>')])
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString('Werkbon van Koeltechniek Noord', $this->renderedPdf('pdf.serviceorder', "/serviceorders/{$order->id}/export/pdf"));
        $this->assertStringContainsString('Keuring door Koeltechniek Noord', $this->renderedPdf('pdf.servicejob', "/servicejobs/{$job->id}/export/pdf"));
    }

    public function test_the_keuring_keeps_its_fire_warning_until_its_closing_is_designed(): void
    {
        $url = $this->keuringOf('WTW-unit');

        $this->assertStringContainsString('Indien de wtw-unit wordt gedemonteerd', $this->textOf($this->renderedPdf('pdf.servicejob', $url)));

        $saved_before_closing = Arr::except(LetterheadDefaults::for(LetterheadKind::servicejob), 'closing');
        GeneralSetting::set(LetterheadKind::servicejob->setting(), json_encode($saved_before_closing));

        $this->assertStringContainsString('Indien de wtw-unit wordt gedemonteerd', $this->textOf($this->renderedPdf('pdf.servicejob', $url)));
    }

    /**
     * A letterhead saved before there was a closing kept the ids its starting
     * point gave the header and footer, numbered from the top. The closing it
     * gets now must be numbered past them, or the editor takes two elements
     * for one.
     */
    public function test_the_closing_added_to_an_older_letterhead_shares_no_id_with_it(): void
    {
        $number = fn (string $id) => (int) Str::after($id, 'default-');

        foreach (array_filter(LetterheadKind::cases(), fn (LetterheadKind $kind) => $kind->isPdf()) as $kind) {
            $layout = LetterheadDefaults::for($kind);
            $before = array_map($number, [...$this->idsIn($layout['header']), ...$this->idsIn($layout['footer'])]);
            $closing = array_map($number, $this->idsIn($layout['closing']));

            $this->assertGreaterThan(max($before), min($closing), $kind->value);
        }
    }

    public function test_the_fire_warning_can_be_reworded_with_placeholders_or_left_out(): void
    {
        $url = $this->keuringOf('WTW-unit');
        $layout = LetterheadDefaults::for(LetterheadKind::servicejob);

        $layout['closing']['children'][0]['html'] = '<p>Na een brand opnieuw keuren: {{product_type}} van {{customer_name}}</p>';
        $this->actingAs($this->admin())->put('/letterheads/servicejob', ['layout' => $layout])->assertSessionHasNoErrors();
        $text = $this->textOf($this->renderedPdf('pdf.servicejob', $url));
        $this->assertStringContainsString('Na een brand opnieuw keuren: WTW-unit van Garage Westerhof', $text);
        $this->assertStringNotContainsString('gedemonteerd', $text);

        $layout['closing']['children'] = [];
        $this->withExceptionHandling()->put('/letterheads/servicejob', ['layout' => $layout])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('opnieuw keuren', $this->textOf($this->renderedPdf('pdf.servicejob', $url)));
    }

    public function test_a_mail_has_no_closing(): void
    {
        $layout = LetterheadDefaults::for(LetterheadKind::email);
        $layout['closing'] = LetterheadDefaults::for(LetterheadKind::servicejob)['closing'];

        $this->actingAs($this->admin())->put('/letterheads/email', ['layout' => $layout])->assertSessionHasErrors('layout');
    }

    public function test_a_mail_to_a_customer_keeps_its_own_look_until_a_letterhead_is_designed(): void
    {
        $default = $this->mailHtml();
        $this->assertStringContainsString('Koeltechniek Noord', $default);
        $this->assertStringContainsString('Bekijk de offerte hier.', $default);
        $this->assertStringNotContainsString('©', $default);

        $this->actingAs($this->admin())
            ->put('/letterheads/email', ['layout' => $this->layoutWithFooter(LetterheadKind::email, '<p>Erkend installateur</p>')])
            ->assertSessionHasNoErrors();

        $saved = $this->mailHtml();
        $this->assertStringContainsString('Erkend installateur', $saved);
        $this->assertStringContainsString('Bekijk de offerte hier.', $saved);
    }

    public function test_text_on_the_letterhead_is_cleaned_before_it_reaches_a_customer(): void
    {
        $this->actingAs($this->admin())
            ->put('/letterheads/email', ['layout' => $this->layoutWithFooter(
                LetterheadKind::email,
                '<p onclick="steal()">Erkend installateur</p><script>steal()</script>',
            )])
            ->assertSessionHasNoErrors();

        $stored = json_encode(Letterhead::current(LetterheadKind::email));
        $html = $this->mailHtml();

        $this->assertStringContainsString('Erkend installateur', $html);
        $this->assertStringNotContainsString('steal()', $stored);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
    }

    public function test_only_who_manages_the_standard_mails_designs_the_letterhead(): void
    {
        $layout = $this->layoutWithFooter(LetterheadKind::email, '<p>Ingebroken</p>');
        $this->actingAs($this->userWithPermissions('serviceorder.read', 'serviceorder.update', 'customer.read'));

        $this->getJson('/letterheads/email')->assertForbidden();
        $this->putJson('/letterheads/email', ['layout' => $layout])->assertForbidden();
        $this->putJson('/letterheads/serviceorder', ['layout' => $layout])->assertForbidden();
        $this->postJson('/letterheads/serviceorder/preview', ['layout' => $layout])->assertForbidden();
        $this->postJson('/letterheads/images', ['image' => UploadedFile::fake()->image('keurmerk.png', 120, 40)])->assertForbidden();

        $this->assertStringNotContainsString('Ingebroken', json_encode(Letterhead::current(LetterheadKind::email)));
        $this->assertSame(0, LetterheadImage::count());

        $this->actingAs($this->userWithPermissions('standardemail.manage'))->get('/letterheads/servicejob')->assertOk();
    }

    public function test_an_unknown_kind_of_letterhead_does_not_exist(): void
    {
        $this->actingAs($this->admin())->getJson('/letterheads/factuur')->assertNotFound();
    }

    public function test_the_preview_is_a_mail_for_mails_and_a_pdf_for_documents(): void
    {
        $this->actingAs($this->admin());

        $this->post('/letterheads/email/preview', ['layout' => $this->layoutWithFooter(LetterheadKind::email, '<p>Voorbeeldvoet</p>')])
            ->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertSee('Voorbeeldvoet');

        $pdf = $this->post('/letterheads/serviceorder/preview', ['layout' => $this->layoutWithFooter(LetterheadKind::serviceorder, '<p>Voet</p>')])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_letterhead_pictures_are_served_by_id_through_files_to_colleagues_only(): void
    {
        $upload = $this->actingAs($this->admin())
            ->postJson('/letterheads/images', ['image' => UploadedFile::fake()->image('keurmerk.png', 120, 40)])
            ->assertCreated();
        $image = LetterheadImage::findOrFail($upload->json('id'));

        $this->assertSame(route('files.letterheadImage', $image), $upload->json('url'));
        $this->assertStringNotContainsString('/storage/', $upload->json('url'));
        $this->assertStringNotContainsString($image->path, $upload->json('url'));
        Storage::disk('public')->assertExists($image->path);

        $this->actingAs($this->userWithPermissions('serviceorder.read'))
            ->get('/files/letterhead-images/' . $image->id)
            ->assertOk();
        $this->getJson('/files/letterhead-images/' . ($image->id + 1000))->assertNotFound();

        auth()->logout();
        $this->getJson('/files/letterhead-images/' . $image->id)->assertUnauthorized();
    }

    /** Fetches the PDF as a person does and gives the HTML it was made from. */
    private function renderedPdf(string $view, string $url): string
    {
        return $this->htmlOfPdf($view, function () use ($url) {
            $response = $this->withoutExceptionHandling()->actingAs($this->admin())->get($url)->assertOk();
            $this->assertStringStartsWith('%PDF', $response->getContent());
        });
    }

    private function mailHtml(): string
    {
        return (new AccessLinkMail('Uw offerte', '<p>Bekijk de offerte hier.</p>', 'https://example.nl/offerte/abc', 'Bekijk offerte'))
            ->render();
    }

    /** A keuring of a machine of this type at Garage Westerhof, by the url of its PDF. */
    private function keuringOf(string $product_type): string
    {
        $job = $this->keuring(Customer::factory()->create(['name' => 'Garage Westerhof']));
        $job->asset->product->productType->update(['name' => $product_type]);

        return "/servicejobs/{$job->id}/export/pdf";
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, string> the id of every element, its parts and table rows and cells included
     */
    private function idsIn(array $node): array
    {
        $ids = [];
        array_walk_recursive($node, function ($value, $key) use (&$ids) {
            if ($key === 'id') {
                $ids[] = $value;
            }
        });

        return $ids;
    }

    private function keuring(Customer $customer): ServiceJob
    {
        $product = Product::factory()->create(['product_type_id' => ProductType::factory()->create()->id]);
        $asset = Asset::factory()->create([
            'product_id' => $product->id,
            'customer_id' => $customer->id,
            'next_service_date' => '2027-01-01',
        ]);

        return ServiceJob::factory()->create([
            'asset_id' => $asset->id,
            'service_order_id' => ServiceOrder::factory()->create(['customer_id' => $customer->id])->id,
            'outcome' => ServiceJobOutcomes::nog_geen_uitkomst->value,
            'days_temporary_approval' => 0,
            'description' => null,
            'completed_on' => null,
        ]);
    }

    /** @return array<string, mixed> the kind's own design with only this text in the footer */
    private function layoutWithFooter(LetterheadKind $kind, string $html): array
    {
        $none = array_fill_keys(Letterhead::SIDES, 0);
        $layout = LetterheadDefaults::for($kind);
        $layout['footer']['children'] = [[
            'id' => 'test-footer-text',
            'type' => 'text',
            'basis' => null,
            'align' => 'center',
            'font_size' => null,
            'html' => $html,
            'padding' => $none,
            'margin' => $none,
        ]];

        return $layout;
    }
}

<?php

namespace Tests\Feature\Quotes;

use App\Domain\Quotes\QuoteForCustomer;
use App\Domain\Quotes\QuotePdf;
use App\Models\Customer;
use App\Models\GeneralSetting;
use App\Models\Quote;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\MakesQuotes;
use Tests\Concerns\ReadsPdfHtml;
use Tests\TestCase;

/**
 * A private customer reads a quote's prices with VAT, a business without:
 * that follows the customer, not the settings, and switching the kind of
 * customer switches it, while a choice made by hand stays. Only how the prices
 * show changes; what the customer pays is the same either way.
 */
class QuoteVatFollowsCustomerTest extends TestCase
{
    use CreatesAuthenticatedUsers;
    use MakesQuotes;
    use ReadsPdfHtml;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->signIn($this->admin());
    }

    public function test_a_private_customer_reads_prices_with_vat_and_a_business_without(): void
    {
        $private = $this->makeQuote();
        $business = $this->makeQuote($this->business());

        $this->assertTrue($private->is_consumer);
        $this->assertFalse($business->is_consumer);
        $this->assertTrue(QuoteForCustomer::of($private)['layout']['incl_vat']);
        $this->assertFalse(QuoteForCustomer::of($business)['layout']['incl_vat']);
    }

    public function test_the_settings_do_not_decide_whether_prices_include_vat(): void
    {
        GeneralSetting::set('quote_layout', json_encode(['incl_vat' => true]));
        $this->assertFalse($this->makeQuote($this->business())->layoutForCustomer()['incl_vat']);

        GeneralSetting::set('quote_layout', json_encode(['incl_vat' => false]));
        $this->assertTrue($this->makeQuote()->layoutForCustomer()['incl_vat']);

        $this->get('/quote-settings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('layoutChoices.incl_vat')
            ->has('layoutChoices.unit_price'));
    }

    public function test_the_amount_to_pay_is_the_same_however_the_prices_show(): void
    {
        $private = $this->makeQuote();
        $business = $this->makeQuote($this->business());
        $this->addLine($private, 100);
        $this->addLine($business, 100);

        foreach ([$private, $business] as $quote) {
            $totals = QuoteForCustomer::of($quote->fresh())['totals'];
            $this->assertSame([100, 21, 121], [$totals['net'], $totals['vat_total'], $totals['gross']]);
        }

        [$private_lines, $private_totals] = explode('<table class="totals">', $this->pdfHtml($private));
        [$business_lines, $business_totals] = explode('<table class="totals">', $this->pdfHtml($business));
        $this->assertStringContainsString("\u{20AC}121,00", $private_lines);
        $this->assertStringNotContainsString("\u{20AC}100,00", $private_lines);
        $this->assertStringContainsString("\u{20AC}100,00", $business_lines);
        $this->assertStringNotContainsString("\u{20AC}121,00", $business_lines);
        $this->assertSame(strstr($private_totals, '</table>', true), strstr($business_totals, '</table>', true), 'The totals read the same for everyone.');
    }

    public function test_switching_the_kind_of_customer_switches_the_prices_and_keeps_the_other_columns(): void
    {
        $quote = $this->makeQuote($this->business());
        $this->patch("/quotes/{$quote->id}", ['layout' => ['unit_price' => false]])->assertSessionHasNoErrors();

        $this->patch("/quotes/{$quote->id}", ['is_consumer' => true])->assertSessionHasNoErrors();
        $layout = $quote->fresh()->layoutForCustomer();
        $this->assertTrue($layout['incl_vat']);
        $this->assertFalse($layout['unit_price']);

        $this->patch("/quotes/{$quote->id}", ['is_consumer' => false])->assertSessionHasNoErrors();
        $layout = $quote->fresh()->layoutForCustomer();
        $this->assertFalse($layout['incl_vat']);
        $this->assertFalse($layout['unit_price']);
    }

    public function test_a_choice_made_by_hand_stays(): void
    {
        $quote = $this->makeQuote($this->business());

        $this->patch("/quotes/{$quote->id}", ['layout' => ['incl_vat' => true]])->assertSessionHasNoErrors();
        $this->patch("/quotes/{$quote->id}", ['title' => 'Andere titel'])->assertSessionHasNoErrors();
        $this->assertTrue($quote->fresh()->layoutForCustomer()['incl_vat']);

        $this->patch("/quotes/{$quote->id}", ['is_consumer' => true, 'layout' => ['incl_vat' => false]])
            ->assertSessionHasNoErrors();
        $this->assertFalse($quote->fresh()->layoutForCustomer()['incl_vat'], 'A layout sent along with the switch wins.');
    }

    public function test_a_copy_for_a_business_does_not_take_over_prices_with_vat(): void
    {
        $source = $this->makeQuote();
        $this->addLine($source);
        $this->patch("/quotes/{$source->id}", ['layout' => ['unit_price' => false]])->assertSessionHasNoErrors();
        $this->assertTrue($source->fresh()->layoutForCustomer()['incl_vat']);

        $this->post("/quotes/{$source->id}/duplicate", ['title' => 'Kopie', 'customer_id' => $this->business()->id])
            ->assertRedirect();

        $copy = Quote::latest('id')->firstOrFail();
        $this->assertFalse($copy->is_consumer);
        $this->assertFalse($copy->layoutForCustomer()['incl_vat']);
        $this->assertFalse($copy->layoutForCustomer()['unit_price']);
    }

    private function business(): Customer
    {
        return Customer::factory()->create([
            'email' => 'inkoop@bedrijf.nl',
            'vat_number' => 'NL123456789B01',
            'chamber_of_commerce_number' => '12345678',
        ]);
    }

    private function pdfHtml(Quote $quote): string
    {
        return $this->htmlOfPdf('pdf.quote', fn () => QuotePdf::render(QuoteForCustomer::of($quote->fresh())));
    }
}

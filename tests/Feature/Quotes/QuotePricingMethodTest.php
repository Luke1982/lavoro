<?php

namespace Tests\Feature\Quotes;

use App\Domain\Quotes\QuoteForCustomer;
use App\Enums\QuotePricingMethods;
use App\Models\QuoteTemplate;
use App\Models\QuoteVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\MakesQuotes;
use Tests\TestCase;

/**
 * Paying for the real hours and materials is called nacalculatie, no longer
 * regie: the only values a quote takes are a fixed price and nacalculatie, the
 * customer reads the new word, and the rename reached the quotes and templates
 * already stored while a version that was sent keeps the words it went out with.
 */
class QuotePricingMethodTest extends TestCase
{
    use CreatesAuthenticatedUsers;
    use MakesQuotes;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->signIn($this->admin());
    }

    public function test_a_quote_is_offered_at_a_fixed_price_or_by_nacalculatie(): void
    {
        $this->assertSame(['Vaste prijs', 'Nacalculatie'], array_column(QuotePricingMethods::cases(), 'value'));
        $this->assertSame('Vaste prijs', $this->makeQuote()->pricing_method->value);
    }

    public function test_regie_is_no_longer_accepted(): void
    {
        $quote = $this->makeQuote();

        $this->patch("/quotes/{$quote->id}", ['pricing_method' => 'Regie'])->assertSessionHasErrors('pricing_method');
        $this->patch("/quotes/{$quote->id}", ['pricing_method' => 'Nacalculatie'])->assertSessionHasNoErrors();

        $this->assertSame('Nacalculatie', DB::table('quotes')->where('id', $quote->id)->value('pricing_method'));
    }

    public function test_the_customer_reads_what_nacalculatie_means(): void
    {
        $quote = $this->makeQuote();
        $this->patch("/quotes/{$quote->id}", ['pricing_method' => 'Nacalculatie'])->assertSessionHasNoErrors();

        $document = QuoteForCustomer::of($quote->fresh());

        $this->assertSame('Nacalculatie', $document['quote']['pricing_method']);
        $this->assertStringContainsString('(nacalculatie)', $document['quote']['pricing_explanation']);
        $this->assertStringNotContainsString('regie', $document['quote']['pricing_explanation']);
    }

    public function test_the_rename_reaches_stored_quotes_and_templates_but_not_sent_versions(): void
    {
        $quote = $this->makeQuote();
        $fixed = $this->makeQuote();
        DB::table('quotes')->where('id', $quote->id)->update(['pricing_method' => 'Regie']);
        $template = QuoteTemplate::create(['name' => 'Regiewerk', 'content' => ['quote' => ['pricing_method' => 'Regie'], 'lines' => []]]);
        $version = QuoteVersion::create([
            'quote_id' => $quote->id,
            'number' => 1,
            'snapshot' => ['quote' => ['number' => $quote->number, 'pricing_method' => 'Regie'], 'lines' => [], 'totals' => []],
        ]);

        (require base_path('database/migrations/tenant/2026_11_27_110000_rename_regie_to_nacalculatie.php'))->up();

        $this->assertSame('Nacalculatie', DB::table('quotes')->where('id', $quote->id)->value('pricing_method'));
        $this->assertSame('Vaste prijs', DB::table('quotes')->where('id', $fixed->id)->value('pricing_method'));
        $this->assertSame('Nacalculatie', $template->fresh()->content['quote']['pricing_method']);
        $this->assertSame('Regie', $version->fresh()->snapshot['quote']['pricing_method']);
    }
}

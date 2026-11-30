<?php

namespace Tests\Feature\Landlord;

use App\Models\Central\Invoice;
use App\Models\Central\PendingCharge;
use App\Models\Tenant;
use App\Services\Invoicer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Tests\Concerns\MakesLandlordData;
use Tests\TestCase;

/**
 * The subscription screen has to give back what is in it.
 *
 * The start date went through optional()->format(), and optional() on text
 * rather than an object returns null. So the field always came up empty, and
 * the very first save wrote that emptiness back: the start date gone, and with
 * it anything ever being invoiced for that customer. Quietly, without an error,
 * and only visible weeks later.
 */
class SubscriptionScreenTest extends TestCase
{
    use MakesLandlordData;

    /**
     * The clock held still.
     *
     * A settlement counts from today, so tests that count days give a different
     * answer tomorrow than today. This one fell over as soon as the date moved:
     * "six of the thirty days" became seven.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-09-07 10:00:00'));
    }

    private function tenant(array $attributes = []): Tenant
    {
        return $this->tenantRow($attributes);
    }

    /**
     * The form as the screen sends it. This runs in step with
     * SubscriptionForm.vue: cents become euros in the field, and whether a
     * discount is in euros or in percent is derived by the screen from what is
     * filled in.
     */
    private function screenPayload(Tenant $tenant, array $overrides = []): array
    {
        $tenant = $tenant->fresh();
        $euro = fn (?int $cents) => ($cents === null || $cents === 0)
            ? ''
            : number_format($cents / 100, 2, '.', '');

        return [
            'subscription_started_on' => $tenant->subscription_started_on,
            'subscription_ends_on' => $tenant->subscription_ends_on ?? '',
            'billing_period' => $tenant->billing_period === 'yearly' ? 'yearly' : 'monthly',
            'package_key' => $tenant->package_key ?? '',
            'extra_field_seats' => (int) $tenant->extra_field_seats,
            'extra_office_seats' => (int) $tenant->extra_office_seats,
            'storage_limit_gb' => (int) $tenant->storage_limit_gb,
            'ai_allowance_euro' => $tenant->ai_allowance_micros === null
                ? ''
                : $euro((int) round($tenant->ai_allowance_micros / 10_000)),
            'discount_type' => $tenant->discount_percent
                ? 'percent'
                : ($tenant->discount_cents ? 'euro' : 'none'),
            'discount_euro' => $euro($tenant->discount_cents),
            'discount_percent' => $tenant->discount_percent ?: '',
            'price_override_euro' => $euro($tenant->price_override_cents),
            'invoice_address' => $tenant->invoice_address ?? '',
            'invoice_email' => $tenant->invoice_email ?? '',
            'invoice_postcode' => $tenant->invoice_postcode ?? '',
            'invoice_city' => $tenant->invoice_city ?? '',
            'vat_number' => $tenant->vat_number ?? '',
            'coc_number' => $tenant->coc_number ?? '',
            'payment_method' => $tenant->payment_method === 'direct_debit' ? 'direct_debit' : 'transfer',
            'iban' => $tenant->iban ?? '',
            'account_holder' => $tenant->account_holder ?? '',
            'mandate_reference' => $tenant->mandate_reference ?? '',
            'mandate_signed_on' => $tenant->mandate_signed_on ?? '',
            'modules' => $tenant->modules ?? [],
            'module_prices' => collect($tenant->module_prices ?? [])->map($euro)->all(),
            ...$overrides,
        ];
    }

    private function filled(): Tenant
    {
        return $this->tenant([
            'package_key' => 'team',
            'billing_period' => 'yearly',
            'subscription_started_on' => '2026-04-15',
            'extra_field_seats' => 3,
            'extra_office_seats' => 2,
            'storage_limit_gb' => 120,
            'modules' => ['quotes', 'assistant'],
            'module_prices' => ['assistant' => 1500],
            'ai_allowance_micros' => 33_750_000,
            'price_override_cents' => 12345,
            'discount_percent' => 7,
            'invoice_address' => 'Straatweg 1',
            'invoice_email' => 'fact@klant.nl',
            'invoice_postcode' => '1234 AB',
            'invoice_city' => 'Amsterdam',
            'vat_number' => 'NL001234567B01',
            'coc_number' => '12345678',
            'payment_method' => 'direct_debit',
            'iban' => 'NL91ABNA0417164300',
            'account_holder' => 'Snelweg BV',
            'mandate_reference' => 'LVR-9',
            'mandate_signed_on' => '2026-02-02',
            'subscription_ends_on' => '2026-12-31',
        ]);
    }

    private function save(Tenant $tenant, array $overrides = [])
    {
        return $this->actingAs($this->landlord(), 'landlord')
            ->put(route('landlord.update', $tenant->id), $this->screenPayload($tenant, $overrides));
    }

    public function test_the_screen_shows_the_start_date_that_is_stored(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-03-01']);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.edit', $tenant->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Landlord/EditPage')
                ->where('tenant.subscription_started_on', '2026-03-01'));
    }

    /**
     * Saving the screen as it stands, without touching anything, must throw
     * nothing away. That is exactly where it went wrong.
     */
    public function test_saving_the_screen_unchanged_keeps_the_start_date(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-03-01']);

        $shown = $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.edit', $tenant->id))
            ->viewData('page')['props']['tenant']['subscription_started_on'];

        $this->actingAs($this->landlord(), 'landlord')
            ->put(route('landlord.update', $tenant->id), $this->screenPayload($tenant, [
                'subscription_started_on' => $shown,
            ]))
            ->assertRedirect();

        $this->assertSame('2026-03-01', $tenant->fresh()->subscription_started_on);
    }

    public function test_a_changed_start_date_is_stored_and_shown_again(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-03-01']);

        $this->actingAs($this->landlord(), 'landlord')
            ->put(route('landlord.update', $tenant->id), $this->screenPayload($tenant, [
                'subscription_started_on' => '2026-05-09',
            ]))
            ->assertRedirect();

        $this->assertSame('2026-05-09', $tenant->fresh()->subscription_started_on);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.edit', $tenant->id))
            ->assertInertia(fn ($page) => $page->where('tenant.subscription_started_on', '2026-05-09'));
    }

    public function test_a_customer_without_a_start_date_is_flagged_in_the_overview(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => null]);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.index'))
            ->assertOk()
            ->assertInertia(function ($page) use ($tenant) {
                $rows = collect($page->toArray()['props']['rows']);
                $mine = $rows->firstWhere('id', $tenant->id);

                $this->assertNotNull($mine, 'de klant hoort in het overzicht te staan');
                $this->assertNull($mine['starts_on'], 'het overzicht moet kunnen zien dat er geen datum is');
            });
    }

    /**
     * Saving the screen without touching anything should change nothing. One of
     * the fields turned out not to hold to that, and then there is no reason at
     * all to assume the rest is fine.
     */
    public function test_saving_the_whole_screen_unchanged_changes_nothing(): void
    {
        $tenant = $this->filled();

        $columns = [
            'package_key', 'billing_period', 'subscription_started_on', 'extra_field_seats',
            'extra_office_seats', 'storage_limit_gb', 'modules', 'module_prices', 'ai_allowance_micros',
            'subscription_ends_on',
            'price_override_cents', 'discount_cents', 'discount_percent', 'invoice_address',
            'invoice_email', 'invoice_postcode', 'invoice_city', 'vat_number', 'coc_number',
            'payment_method', 'iban', 'account_holder', 'mandate_reference', 'mandate_signed_on',
        ];

        $before = collect($tenant->fresh()->getAttributes())->only($columns)->all();

        $this->save($tenant)->assertRedirect();

        $this->assertSame($before, collect($tenant->fresh()->getAttributes())->only($columns)->all());
    }

    public function test_a_discount_in_euros_replaces_one_in_percent(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['discount_type' => 'euro', 'discount_euro' => '25.00'])->assertRedirect();

        $this->assertSame(2500, $tenant->fresh()->discount_cents);
        $this->assertNull($tenant->fresh()->discount_percent);
    }

    public function test_no_discount_clears_both_kinds(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['discount_type' => 'none'])->assertRedirect();

        $this->assertNull($tenant->fresh()->discount_cents);
        $this->assertNull($tenant->fresh()->discount_percent);
    }

    public function test_clearing_the_agreed_price_brings_back_the_build_up(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['price_override_euro' => ''])->assertRedirect();

        $this->assertNull($tenant->fresh()->price_override_cents);
    }

    public function test_clearing_the_ai_allowance_returns_to_the_standard_one(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['ai_allowance_euro' => ''])->assertRedirect();

        $this->assertNull($tenant->fresh()->ai_allowance_micros);

        $this->save($tenant->fresh(), ['ai_allowance_euro' => '40.00'])->assertRedirect();

        $this->assertSame(40_000_000, $tenant->fresh()->ai_allowance_micros);
    }

    public function test_modules_can_be_added_and_taken_away(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['modules' => ['quotes', 'invoices', 'assistant']])->assertRedirect();
        $this->assertSame(['quotes', 'invoices', 'assistant'], $tenant->fresh()->modules);

        $this->save($tenant->fresh(), ['modules' => []])->assertRedirect();
        $this->assertSame([], $tenant->fresh()->modules);
    }

    public function test_direct_debit_needs_its_mandate_details(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['iban' => '', 'mandate_reference' => '', 'mandate_signed_on' => ''])
            ->assertSessionHasErrors(['iban', 'mandate_reference', 'mandate_signed_on']);

        $this->assertSame('NL91ABNA0417164300', $tenant->fresh()->iban);
    }

    public function test_switching_back_to_a_transfer_keeps_the_bank_details_on_file(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['payment_method' => 'transfer'])->assertRedirect();

        $this->assertSame('transfer', $tenant->fresh()->payment_method);
        $this->assertSame('NL91ABNA0417164300', $tenant->fresh()->iban);
    }

    public function test_a_module_keeps_the_price_that_was_agreed_for_it(): void
    {
        $tenant = $this->filled();

        $this->save($tenant, ['module_prices' => ['assistant' => '9.95', 'quotes' => '']])->assertRedirect();

        $this->assertSame(['assistant' => 995], $tenant->fresh()->module_prices);
    }

    /**
     * A price belongs to a module the customer has. If the module goes, the
     * agreement should not stay behind to come back quietly when it is switched
     * on again.
     */
    public function test_taking_a_module_away_takes_its_agreed_price_with_it(): void
    {
        $tenant = $this->filled();

        $this->assertSame(['assistant' => 1500], $tenant->module_prices);

        $this->save($tenant, ['modules' => ['quotes']])->assertRedirect();

        $this->assertSame([], $tenant->fresh()->module_prices);
    }

    /**
     * A settlement belongs to a package change, not to an extension.
     *
     * Someone adding a module has changed nothing: that module travels along
     * with the next invoice. A line working out how many days they already had
     * the module makes the invoice unreadable over a couple of euros.
     */
    public function test_adding_a_module_settles_nothing(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['modules' => ['assistant']])->assertRedirect();

        $this->assertCount(0, (new Invoicer($tenant))->pendingCharges());
    }

    public function test_agreeing_a_price_for_a_module_settles_nothing(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-09-01',
            'modules' => ['assistant'],
        ]);

        $this->save($tenant, ['module_prices' => ['assistant' => '15.00']])->assertRedirect();

        $this->assertSame(['assistant' => 1500], $tenant->fresh()->module_prices);
        $this->assertCount(0, (new Invoicer($tenant))->pendingCharges());
    }

    public function test_extra_seats_and_storage_settle_nothing(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['extra_field_seats' => 3, 'storage_limit_gb' => 200])->assertRedirect();

        $this->assertCount(0, (new Invoicer($tenant))->pendingCharges());
    }

    public function test_changing_the_package_does_settle(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['package_key' => 'team'])->assertRedirect();

        $charges = (new Invoicer($tenant))->pendingCharges();

        $this->assertCount(1, $charges);
        $this->assertStringContainsString('Starter naar Team', $charges->first()->description);
    }

    /**
     * A different price for the same package is a package change too: the
     * subscription line on the invoice changes because of it.
     */
    public function test_changing_the_agreed_package_price_does_settle(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['price_override_euro' => '10.00'])->assertRedirect();

        $this->assertCount(1, (new Invoicer($tenant))->pendingCharges());
    }

    /**
     * The reported case. A price agreed while the start date still said a month
     * earlier: the settlement counted the days since that date as days on the
     * old price. Moving the start date past the change made those days days
     * on which nothing ran, and the settlement stayed on the next invoice all
     * the same.
     */
    public function test_moving_the_start_date_past_a_change_takes_its_settlement_away(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-08-10']);

        $this->save($tenant, ['price_override_euro' => '10.00'])->assertRedirect();
        $this->assertCount(1, (new Invoicer($tenant))->pendingCharges());

        $this->save($tenant, ['subscription_started_on' => '2026-09-10'])->assertRedirect();

        $this->assertCount(0, (new Invoicer($tenant->fresh()))->pendingCharges());
    }

    /**
     * Everything agreed before the subscription starts is the agreement itself,
     * not a change to it. Also when a term switch left an anchor behind from
     * before the start date was moved.
     */
    public function test_a_price_agreed_before_the_subscription_starts_settles_nothing(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-09-10',
            'billing_period_started_on' => '2026-08-10',
        ]);

        $this->save($tenant, ['price_override_euro' => '10.00'])->assertRedirect();

        $this->assertCount(0, (new Invoicer($tenant))->pendingCharges());
    }

    /**
     * The billing card showed what could be invoiced today. For a customer who
     * starts next week that is nothing, and a settlement alone then read as
     * the monthly amount.
     */
    public function test_the_billing_card_shows_the_first_invoice_of_a_customer_who_has_not_started(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-10']);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.edit', $tenant->id))
            ->assertInertia(fn ($page) => $page
                ->where('billing.next_on', '2026-09-10')
                ->where('billing.next.total_cents', 2750)
                ->where('billing.next.lines.0.amount_cents', 2750));
    }

    /** Spee: a fixed price of € 100 with four extra office seats is € 100, and says what it includes. */
    public function test_a_fixed_price_includes_the_seats_and_the_screen_says_so(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-09-10',
            'package_key' => 'business',
            'extra_office_seats' => 4,
            'price_override_cents' => 10000,
        ]);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.edit', $tenant->id))
            ->assertInertia(fn ($page) => $page
                ->where('subscription.total_cents', 10000)
                ->where('subscription.lines.0.description', 'Abonnement Lavoro Business (met 4 extra kantoorplekken)')
                ->where('subscription.lines.0.detail', 'vaste prijs, normaal € 262,00')
                ->where('billing.next.total_cents', 10000));
    }

    public function test_the_invoice_list_says_when_the_first_invoice_can_be_made(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-10']);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.invoices', $tenant->id))
            ->assertInertia(fn ($page) => $page
                ->where('is_due', false)
                ->where('next_invoice_on', '2026-09-10')
                ->where('starts_on', '2026-09-10')
                ->where('preview.total_cents', 2750));
    }

    /** 2026-LVR-9: the hourly round invoiced a settlement for a customer who had not started. */
    public function test_the_hourly_round_leaves_a_customer_who_has_not_started_alone(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-10']);
        PendingCharge::on('central')->create([
            'tenant_id' => $tenant->id, 'kind' => 'topup', 'description' => 'AI-tegoed', 'amount_cents' => 2500,
        ]);

        $this->artisan('invoices:issue', ['--tenant' => $tenant->id])->assertSuccessful();

        $this->assertSame(0, Invoice::on('central')->where('tenant_id', $tenant->id)->count());

        $this->artisan('invoices:issue', ['--tenant' => $tenant->id, '--on' => '2026-09-10'])->assertSuccessful();

        $this->assertSame(1, Invoice::on('central')->where('tenant_id', $tenant->id)->count());
    }

    public function test_auto_invoicing_can_be_switched_off_per_customer(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['auto_invoicing' => false])->assertRedirect();

        $this->assertFalse($tenant->refresh()->auto_invoicing);

        $this->artisan('invoices:issue', ['--tenant' => $tenant->id])->assertSuccessful();

        $this->assertSame(0, Invoice::on('central')->where('tenant_id', $tenant->id)->count());
        $this->assertTrue((new Invoicer($tenant))->isDue(), 'met de hand kan het nog wel');
    }

    /**
     * A fixed price covers the seats too: € 40 fixed on € 27,50 of package
     * with € 30 of seats is a reduction, and settles as one.
     */
    public function test_setting_a_fixed_price_settles_against_the_package_with_its_seats(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01', 'extra_field_seats' => 2]);
        (new Invoicer($tenant))->issue();

        $this->save($tenant, ['price_override_euro' => '40.00'])->assertRedirect();

        $this->assertSame(-1400, (int) (new Invoicer($tenant))->pendingCharges()->sum('amount_cents'));
    }

    /** The settlement Spee got on 2026-LVR-9: deleting that invoice drops it for good. */
    public function test_deleting_an_invoice_drops_a_settlement_from_before_the_start(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-10']);
        $charge = PendingCharge::on('central')->create([
            'tenant_id' => $tenant->id, 'kind' => 'proration', 'description' => 'Verrekening',
            'amount_cents' => 5419, 'data' => ['changed_on' => '2026-09-01'],
        ]);
        $invoice = Invoice::on('central')->create([
            'tenant_id' => $tenant->id, 'number' => '2026-LVR-99', 'issued_on' => '2026-09-01', 'due_on' => '2026-09-15',
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30',
            'subtotal_cents' => 5419, 'total_cents' => 5419, 'vat_cents' => 1138, 'gross_cents' => 6557,
        ]);
        $charge->update(['invoice_id' => $invoice->id]);

        $this->actingAs($this->landlord(), 'landlord')
            ->delete("/beheer/{$tenant->id}/facturen/{$invoice->id}")
            ->assertSessionHas('status');

        $this->assertNull(PendingCharge::on('central')->find($charge->id));
    }

    /** A package change and a module in one go settles only the package. */
    public function test_a_package_switch_with_a_module_settles_only_the_package(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['package_key' => 'team', 'modules' => ['assistant']])->assertRedirect();

        $charge = (new Invoicer($tenant))->pendingCharges()->first();

        $this->assertSame(-(int) round((8750 - 2750) * 6 / 30), (int) $charge->amount_cents);
    }

    public function test_switching_a_module_on_records_the_day_it_started(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['modules' => ['assistant']])->assertRedirect();

        $this->assertSame(
            [Carbon::now()->toDateString()],
            array_values($tenant->fresh()->module_started_on),
        );
    }

    public function test_a_module_that_stays_keeps_the_day_it_started(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-09-01',
            'modules' => ['assistant'],
            'module_started_on' => ['assistant' => '2026-06-12'],
        ]);

        $this->save($tenant, ['modules' => ['assistant', 'quotes']])->assertRedirect();

        $dates = $tenant->fresh()->module_started_on;

        $this->assertSame('2026-06-12', $dates['assistant'], 'die stond er al');
        $this->assertSame(Carbon::now()->toDateString(), $dates['quotes'], 'deze is nieuw');
    }

    /** Out and back in counts again: otherwise it would be free retroactively. */
    public function test_switching_a_module_off_forgets_when_it_started(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-09-01',
            'modules' => ['assistant'],
            'module_started_on' => ['assistant' => '2026-06-12'],
        ]);

        $this->save($tenant, ['modules' => []])->assertRedirect();

        $this->assertSame([], $tenant->fresh()->module_started_on);
    }

    public function test_a_cancellation_is_stored_and_shown_again(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['subscription_ends_on' => '2026-09-20'])->assertRedirect();

        $this->assertSame('2026-09-20', $tenant->fresh()->subscription_ends_on);

        $this->actingAs($this->landlord(), 'landlord')
            ->get(route('landlord.edit', $tenant->id))
            ->assertInertia(fn ($page) => $page->where('tenant.subscription_ends_on', '2026-09-20'));
    }

    public function test_a_cancellation_cannot_end_before_it_started(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['subscription_ends_on' => '2026-08-01'])
            ->assertSessionHasErrors('subscription_ends_on');
    }

    /**
     * If the month has been invoiced, the days after the last day are paid for
     * and not used. Those should come back.
     */
    public function test_cancelling_an_invoiced_month_gives_the_unused_days_back(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        (new Invoicer($tenant))->issue(CarbonImmutable::parse('2026-09-01'));

        $this->save($tenant, ['subscription_ends_on' => '2026-09-20'])->assertRedirect();

        $charge = (new Invoicer($tenant))->pendingCharges()->first();

        $this->assertSame(-(int) round(2750 * 10 / 30), (int) $charge->amount_cents);
        $this->assertStringContainsString('opzegging per 20-09-2026', $charge->description);
    }

    public function test_withdrawing_a_cancellation_takes_the_credit_back(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        (new Invoicer($tenant))->issue(CarbonImmutable::parse('2026-09-01'));

        $this->save($tenant, ['subscription_ends_on' => '2026-09-20'])->assertRedirect();
        $this->assertCount(1, (new Invoicer($tenant))->pendingCharges());

        $this->save($tenant->fresh(), ['subscription_ends_on' => ''])->assertRedirect();

        $this->assertNull($tenant->fresh()->subscription_ends_on);
        $this->assertCount(0, (new Invoicer($tenant))->pendingCharges());
    }

    /** Not invoiced yet: the invoice already charges up to and including the last day. */
    public function test_cancelling_a_month_that_was_not_invoiced_yet_settles_nothing(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        $this->save($tenant, ['subscription_ends_on' => '2026-09-20'])->assertRedirect();

        $this->assertCount(0, (new Invoicer($tenant))->pendingCharges());

        $this->assertSame(
            (int) round(2750 * 20 / 30),
            (new Invoicer($tenant->fresh()))->issue(CarbonImmutable::parse('2026-09-07'))->total_cents,
        );
    }

    public function test_nothing_is_billed_after_the_subscription_ended(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-09-01',
            'subscription_ends_on' => '2026-09-20',
        ]);

        $invoicer = new Invoicer($tenant);

        $this->assertTrue($invoicer->isDue(CarbonImmutable::parse('2026-09-07')));
        $this->assertFalse($invoicer->isDue(CarbonImmutable::parse('2026-10-07')));

        /**
         * September itself is still listed: that month was never invoiced and
         * runs up to and including the twentieth. What comes after the
         * cancellation is not.
         */
        $missed = $invoicer->unbilledPeriods(CarbonImmutable::parse('2026-12-01'));

        $this->assertCount(1, $missed);
        $this->assertSame('01-09-2026', $missed[0]['start']->format('d-m-Y'));
    }

    /**
     * Monthly to yearly gave the customer the rest of the year for free: the
     * yearly period started on the start date, and that month was already paid
     * for, so the whole year counted as invoiced.
     *
     * The new term starts at the first period that has not been paid for, and
     * never in the past.
     */
    public function test_switching_to_yearly_starts_the_year_after_the_month_that_was_paid(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-09-01']);

        (new Invoicer($tenant))->issue(CarbonImmutable::parse('2026-09-01'));

        $this->save($tenant, ['billing_period' => 'yearly'])->assertRedirect();

        $this->assertSame('2026-10-01', $tenant->fresh()->billing_period_started_on);

        $invoicer = new Invoicer($tenant->fresh());
        [$start, $end] = $invoicer->periodFor(CarbonImmutable::parse('2026-10-05'));

        $this->assertSame('01-10-2026', $start->format('d-m-Y'));
        $this->assertSame('30-09-2027', $end->format('d-m-Y'));
        $this->assertTrue($invoicer->isDue(CarbonImmutable::parse('2026-10-05')), 'het jaar moet gefactureerd worden');
    }

    /** A term change must not push the months before it out of sight. */
    public function test_switching_the_term_keeps_earlier_unbilled_months_visible(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-06-01']);

        $this->save($tenant, ['billing_period' => 'yearly'])->assertRedirect();

        $missed = (new Invoicer($tenant->fresh()))->unbilledPeriods(CarbonImmutable::parse('2026-09-05'));

        $this->assertNotEmpty($missed, 'juni tot en met augustus is nooit gefactureerd');
        $this->assertSame('01-06-2026', $missed[0]['start']->format('d-m-Y'));
    }

    /**
     * A customer who has already paid the current year up front should not get
     * monthly invoices straight away. Those start once the year is over.
     */
    public function test_switching_to_monthly_waits_until_the_paid_year_is_over(): void
    {
        $tenant = $this->tenant([
            'subscription_started_on' => '2026-01-01',
            'billing_period' => 'yearly',
        ]);

        (new Invoicer($tenant))->issue(CarbonImmutable::parse('2026-01-01'));

        $this->save($tenant, ['billing_period' => 'monthly'])->assertRedirect();

        $this->assertSame('2027-01-01', $tenant->fresh()->billing_period_started_on);
        $this->assertFalse((new Invoicer($tenant->fresh()))->isDue(CarbonImmutable::parse('2026-07-01')));
        $this->assertTrue((new Invoicer($tenant->fresh()))->isDue(CarbonImmutable::parse('2027-01-05')));
    }

    public function test_leaving_the_term_alone_leaves_the_anchor_alone(): void
    {
        $tenant = $this->tenant(['subscription_started_on' => '2026-01-01']);

        $this->save($tenant, ['package_key' => 'team'])->assertRedirect();

        $this->assertNull($tenant->fresh()->billing_period_started_on);
    }
}

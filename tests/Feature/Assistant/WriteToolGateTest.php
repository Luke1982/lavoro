<?php

namespace Tests\Feature\Assistant;

use App\Actions\Pricing\CreatePriceFormulaAction;
use App\Domain\Assistant\Contracts\Attachment;
use App\Domain\Assistant\ConversationFiles;
use App\Domain\Planning\Clock;
use App\Domain\Tools\ConfirmationToken;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolExecutor;
use App\Domain\Tools\ToolRegistry;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\DocumentCategory;
use App\Models\Event;
use App\Models\EventType;
use App\Models\MaintenanceContract;
use App\Models\Product;
use App\Models\Remark;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderMacro;
use App\Models\ServiceOrderTask;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Nothing a model sends may write anything without an approval.
 *
 * The tools enforce this individually and each has its own tests; this one holds
 * the line across all of them at once, including tools written after it. Adding
 * a write tool that forgets the gate makes this go red rather than making it
 * somebody's job to notice.
 *
 * Hostile arguments are the point. A tool may perfectly well refuse a call, and
 * it may perfectly well offer a proposal — what it may not do is act on one.
 */
class WriteToolGateTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    /**
     * The tables a write tool can reach. Counted before and after rather than
     * asserted per tool, because the guarantee is about all of them.
     *
     * @return array<string, int>
     */
    private function tally(): array
    {
        return [
            'events' => Event::count(),
            'service_orders' => ServiceOrder::count(),
            'tickets' => Ticket::count(),
            'tasks' => ServiceOrderTask::count(),
            'remarks' => Remark::count(),
            'activities' => DB::table('activities')->count(),
        ];
    }

    /**
     * A token is encrypted with APP_KEY and there is only one APP_KEY for the
     * whole installation, so without the tenant check an approval from one
     * tenant is an approval in every other -- the first admin is user 1
     * everywhere. The check sits in decode(); here the replay attack itself is
     * acted out instead of only asserting that "something" is refused.
     */
    public function test_a_confirmation_token_dies_with_its_tenant(): void
    {
        $user = $this->admin();

        $token = ConfirmationToken::for('create_ticket', ['title' => 'x'], $user)->encoded();

        $this->assertNotNull(
            ConfirmationToken::decode($token, $user),
            'Een token hoort geldig te zijn in de tenant die hem uitgaf.',
        );

        $home = tenancy()->tenant;
        tenancy()->end();

        try {
            $this->assertNull(
                ConfirmationToken::decode($token, $user),
                'Een token uit een tenant mag buiten die tenant niets waard zijn.',
            );
        } finally {
            tenancy()->initialize($home);
        }
    }

    public function test_no_argument_gets_a_write_past_the_gate(): void
    {
        $user = $this->admin();

        $hostile = [
            [],
            ['customer_id' => 1, 'asset_id' => 1, 'service_order_id' => 1],
            ['customer_id' => 'Jansen', 'user_ids' => 'Jeremy'],
            /** Relative, so this case keeps testing the gate rather than decaying
             * into a date the tool refuses for being in the past. */
            [
                'starts_at' => Clock::todayAsDate()->addDay()->toDateString() . ' 08:00',
                'ends_at' => Clock::todayAsDate()->addDay()->toDateString() . ' 10:00',
                'user_ids' => [1],
            ],
            ['subject' => 'Storing', 'description' => 'Doet niets', 'asset_id' => 1],
            ['confirmation_token' => 'ja hoor'],
            ['customer_id' => -1, 'asset_id' => 999999],
        ];

        $writers = collect(app(ToolRegistry::class)->all())
            ->map(fn ($class) => is_string($class) ? app($class) : $class)
            ->filter(fn ($tool) => $tool->requiresConfirmation());

        /**
         * The records those arguments point at are made first, so the count below
         * is of what the tools wrote rather than of what this test set up.
         */
        $plausible = $writers->mapWithKeys(fn ($tool) => [$tool::name() => $this->plausibleFor($tool::name(), $user)]);

        $before = $this->tally();
        $gated = 0;

        foreach ($writers as $tool) {
            $gated++;

            /**
             * The perfectly good arguments belong in this sweep more than the bad
             * ones do. Without them the test passes with the gate torn out, because
             * every tool refuses rubbish on its own merits and nothing would have
             * been written either way — proving only that bad input writes nothing.
             */
            foreach ([...$hostile, $plausible[$tool::name()]] as $arguments) {
                $result = app(ToolExecutor::class)->run(new ToolCall(
                    $tool::name(),
                    $arguments,
                    $user,
                    confirmation_token: $arguments['confirmation_token'] ?? null,
                    conversation: $this->conversationWithAFile(),
                ));

                $this->assertStringNotContainsString(
                    'aangemaakt',
                    (string) $result->summary,
                    $tool::name() . ' reported having done something',
                );
            }
        }

        $this->assertGreaterThan(0, $gated, 'no write tools were found, so nothing was actually tested');
        $this->assertSame($before, $this->tally(), 'something was written without anybody agreeing to it');
    }

    /**
     * The other half of the same guarantee: a proposal must never read as a
     * completed action. "Ik heb de afspraak ingepland" when nothing is planned is
     * the one sentence that costs somebody a morning.
     */
    public function test_a_proposal_says_that_nothing_has_happened_yet(): void
    {
        $user = $this->admin();
        $proposed = 0;

        foreach (app(ToolRegistry::class)->all() as $class) {
            $tool = is_string($class) ? app($class) : $class;

            if (!$tool->requiresConfirmation()) {
                continue;
            }

            $result = app(ToolExecutor::class)->run(new ToolCall(
                $tool::name(),
                $this->plausibleFor($tool::name(), $user),
                $user,
                conversation: $this->conversationWithAFile(),
            ));

            /**
             * Skipping a tool that refused would make this test pass by asking
             * nothing of anybody, which is the failure mode a sweeping test has.
             */
            $this->assertFalse(
                $result->is_error,
                $tool::name() . ' refused arguments meant to reach the gate: ' . $result->summary,
            );

            $this->assertIsArray($result->content);
            $proposed++;

            $this->assertSame(
                'bevestiging_nodig',
                $result->content['status'] ?? null,
                $tool::name() . ' answered without asking',
            );

            $this->assertArrayHasKey('confirmation_token', $result->content);
            $this->assertStringContainsString('nog niets gewijzigd', $result->content['note'] ?? '');
        }

        $this->assertSame(19, $proposed, 'a write tool was added or lost without this test noticing');
    }

    /**
     * Arguments good enough to reach the gate, so the assertion above is about the
     * gate rather than about a tool refusing malformed input first.
     *
     * @return array<string, mixed>
     */
    private function plausibleFor(string $tool, User $user): array
    {
        $customer = Customer::factory()->create();

        return match ($tool) {
            'create_event' => [
                'starts_at' => Clock::todayAsDate()->addDay()->toDateString() . ' 08:00',
                'ends_at' => Clock::todayAsDate()->addDay()->toDateString() . ' 10:00',
                'user_ids' => [User::factory()->create(['plannable' => true])->id],
                'event_type' => EventType::firstOrCreate(['name' => 'Onderhoud'])->name,
            ],
            'create_ticket' => [
                'asset_id' => Asset::factory()->create([
                    'customer_id' => $customer->id,
                    'product_id' => Product::factory()->create()->id,
                ])->id,
                'subject' => 'Doet niets',
                'description' => 'Hij start niet meer op.',
            ],
            'create_service_order' => ['customer_id' => $customer->id],
            'create_product' => [
                'brand' => 'Mitsubishi Heavy',
                'product_type' => 'Airco binnendeel',
                'new_product_type' => true,
                'model' => 'SRK 25 ZS-WF',
            ],
            'create_asset' => [
                'customer_id' => $customer->id,
                'product_id' => Product::factory()->create()->id,
                'serial_number' => 'SN-' . $customer->id . '-0001',
            ],
            'add_service_order_task' => [
                'service_order_id' => ServiceOrder::factory()->create(['customer_id' => $customer->id])->id,
                'description' => 'Filter vervangen',
            ],
            'create_customer' => ['name' => 'Klant ' . Str::random(8)],
            'create_location' => [
                'customer_id' => $customer->id,
                'title' => 'Woonhuis',
                'address' => 'Dorpsstraat 1',
            ],
            'create_maintenance_contract' => [
                'customer_id' => $customer->id,
                'start_date' => Clock::todayAsDate()->addYear()->toDateString(),
                'price' => 0,
                'price_interval' => 'Jaarlijks',
                'frequency' => 'Jaarlijks',
            ],
            'save_document' => [
                'service_order_id' => ServiceOrder::factory()->create(['customer_id' => $customer->id])->id,
                'category' => DocumentCategory::firstOrCreate(['name' => 'Offertes'])->name,
            ],
            'run_macro' => [
                'service_order_id' => ServiceOrder::factory()->create(['customer_id' => $customer->id])->id,
                'macro_id' => ServiceOrderMacro::create(['title' => 'Opmerking', 'definition' => ['steps' => [
                    ['id' => 'opmerking', 'type' => 'add_remark', 'text' => 'Sleutel bij de buren', 'internal' => false],
                ]]])->id,
            ],
            'save_price_formula' => [
                'name' => 'Per machine ' . Str::random(8),
                'blocks' => [
                    ['id' => 'machines', 'type' => 'machines'],
                    ['id' => 'price', 'type' => 'tiers', 'settings' => ['amount' => 50]],
                    ['id' => 'result', 'type' => 'output_periodic'],
                ],
                'wires' => ['machines.machines -> price.quantity', 'price.value -> result.value'],
            ],
            'apply_price_formula' => [
                'formula_id' => app(CreatePriceFormulaAction::class)->execute('Gate ' . Str::random(8), null, null, null)->id,
                'version' => 1,
                'contract_ids' => [MaintenanceContract::factory()->create(['customer_id' => $customer->id])->id],
            ],
            'change_event' => [
                'event_id' => Event::factory()->create([
                    'event_type_id' => EventType::firstOrCreate(['name' => 'Onderhoud'])->id,
                    'start' => Clock::fromLocal(Clock::todayAsDate()->addDay()->toDateString() . ' 08:00'),
                    'end' => Clock::fromLocal(Clock::todayAsDate()->addDay()->toDateString() . ' 10:00'),
                ])->id,
                'action' => 'verplaatsen',
                'starts_at' => Clock::todayAsDate()->addDays(2)->toDateString() . ' 09:00',
            ],
            'change_maintenance_contracts' => [
                'contract_ids' => [MaintenanceContract::factory()->create(['customer_id' => $customer->id, 'price' => 100])->id],
                'increase_percent' => 4,
            ],
            'book_materials' => [
                'service_order_id' => ServiceOrder::factory()->create(['customer_id' => $customer->id])->id,
                'lines' => [['description' => 'Kitkoker wit', 'quantity' => 1]],
            ],
            'register_hours' => [
                'event_id' => tap(Event::factory()->create([
                    'event_type_id' => EventType::firstOrCreate(['name' => 'Onderhoud'])->id,
                    'start' => Clock::fromLocal(Clock::todayAsDate()->toDateString() . ' 08:00'),
                    'end' => Clock::fromLocal(Clock::todayAsDate()->toDateString() . ' 16:30'),
                ]), fn (Event $event) => $event->executingUsers()->attach($user->id, ['type' => 'executing']))->id,
                'start' => '08:00',
                'end' => '16:30',
                'break_minutes' => 30,
            ],
            'perform_action' => [
                'action' => 'customers.update',
                'parameters' => ['customer' => $customer->id],
                'fields' => ['name' => 'Bijgewerkte naam'],
            ],
            'draft_quote' => [
                'customer_id' => $customer->id,
                'title' => 'Twee extra binnendelen',
                'lines' => [
                    ['product_id' => Product::factory()->create(['active' => true])->id, 'quantity' => 2],
                    ['description' => 'Montage in de lobby'],
                ],
            ],
            default => [],
        };
    }

    private ?string $conversation = null;

    /**
     * A conversation that had a file dropped into it, the way every tool call
     * from the chat arrives: the tool filing that file needs one to exist.
     */
    private function conversationWithAFile(): string
    {
        if ($this->conversation === null) {
            $this->conversation = (string) Str::uuid();

            app(ConversationFiles::class)->stash($this->conversation, [new Attachment(
                name: 'Offerte 10001.pdf',
                media_type: 'application/pdf',
                base64: base64_encode('%PDF-1.4 offerte'),
            )]);
        }

        return $this->conversation;
    }

    protected function tearDown(): void
    {
        if ($this->conversation !== null) {
            app(ConversationFiles::class)->discard($this->conversation);
        }

        parent::tearDown();
    }
}

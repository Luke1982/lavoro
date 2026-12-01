<?php

namespace Tests\Feature\Search;

use App\Domain\Search\Searchers\EventSearch;
use App\Domain\Search\SearchHit;
use App\Models\Customer;
use App\Models\Event;
use App\Models\EventType;
use App\Models\Location;
use App\Models\Project;
use App\Models\ServiceOrder;
use App\Models\User;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Finding an appointment by what somebody remembers of it: the address as
 * typed or pasted on one line, the purchase order number, the project. The
 * planner's search and the spotlight ask the same question, so a phone,
 * where the planner has no search bar, finds the same appointments, and
 * neither shows anybody an appointment they could not open by hand.
 */
class AppointmentSearchTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private ?EventType $event_type = null;

    private function appointment(array $attributes = []): Event
    {
        $this->event_type ??= EventType::factory()->create();

        return Event::factory()->create([
            'name' => 'Afspraak',
            'event_type_id' => $this->event_type->id,
            'start' => now()->addDays(2),
            'end' => now()->addDays(2)->addHour(),
            ...$attributes,
        ]);
    }

    private function onOrder(array $order_attributes, array $event_attributes = []): Event
    {
        $order = ServiceOrder::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
            ...$order_attributes,
        ]);
        $event = $this->appointment($event_attributes);
        $event->serviceOrders()->attach($order->id);

        return $event;
    }

    private function planner(): User
    {
        return $this->userWithPermissions('event.read', 'event.see_all');
    }

    /** @return array<int, int> */
    private function found(string $term, ?User $user = null): array
    {
        return collect($this->actingAs($user ?? $this->planner())->getJson('/api/events/search?q=' . urlencode($term))->assertOk()->json())
            ->pluck('id')
            ->all();
    }

    /** @return array<int, SearchHit> */
    private function spotlight(string $term, User $user): array
    {
        return (new EventSearch)->search($user, $term, 5);
    }

    public function test_a_customer_address_typed_on_one_line_finds_the_appointment(): void
    {
        $customer = Customer::factory()->create(['address' => 'Stationsweg 45', 'postal_code' => '3011 CE', 'city' => 'Rotterdam']);
        $event = $this->appointment(['no_service_order' => true]);
        $event->syncCustomers([$customer->id]);
        $other = $this->appointment();

        $this->assertSame([$event->id], $this->found('Stationsweg 45, 3011CE Rotterdam'));
        $this->assertSame([$event->id], $this->found('3011ce'));
        $this->assertNotContains($other->id, $this->found('Stationsweg'));
    }

    public function test_the_address_of_the_werkbons_customer_finds_the_appointment(): void
    {
        $event = $this->appointment();
        $order = ServiceOrder::factory()->create([
            'customer_id' => Customer::factory()->create(['address' => 'Kerkstraat 7', 'postal_code' => '1234 AB', 'city' => 'Lent'])->id,
        ]);
        $event->serviceOrders()->attach($order->id);

        $this->assertSame([$event->id], $this->found('kerkstraat 7, 1234AB'));
    }

    public function test_the_address_of_the_linked_location_finds_the_appointment(): void
    {
        $location = Location::factory()->create(['address' => 'Prins Hendrikkade 12', 'postal_code' => '1012 AB', 'city' => 'Amsterdam']);
        $event = $this->appointment(['location_id' => $location->id]);

        $this->assertSame([$event->id], $this->found('prins-hendrikkade 12'));
    }

    public function test_the_free_location_on_the_appointment_or_werkbon_finds_it(): void
    {
        $on_event = $this->appointment(['location' => "Dorpsstraat 1-A, 't Zand"]);
        $on_order = $this->onOrder(['execution_location' => 'Molenweg 99, Zwolle']);

        $this->assertSame([$on_event->id], $this->found('dorpsstraat 1a tzand'));
        $this->assertSame([$on_order->id], $this->found('Molenweg 99 Zwolle'));
    }

    public function test_the_purchase_order_number_finds_the_appointment(): void
    {
        $event = $this->onOrder(['external_purchaseorder_no' => 'PO-77812']);

        $this->assertSame([$event->id], $this->found('PO-77812'));
    }

    public function test_the_project_finds_the_appointment(): void
    {
        $project = Project::create([
            'title' => 'Nieuwbouw Zuidas',
            'customer_id' => Customer::factory()->create()->id,
            'project_manager_id' => User::factory()->create()->id,
            'status' => 'Niet gestart',
        ]);
        $event = $this->onOrder(['project_id' => $project->id]);

        $this->assertSame([$event->id], $this->found('Zuidas'));
    }

    public function test_punctuation_alone_or_a_wildcard_finds_nothing(): void
    {
        $this->appointment(['location' => 'Dorpsstraat 1']);
        $this->onOrder(['execution_location' => 'Molenweg 99']);

        $this->assertSame([], $this->found(', .'));
        $this->assertSame([], $this->found('%%'));
        $this->assertSame([], $this->found('__'));
    }

    public function test_the_spotlight_finds_an_appointment_by_address_and_links_to_it_in_the_planner(): void
    {
        $event = $this->onOrder(['execution_location' => 'Molenweg 99, Zwolle']);

        $hits = $this->spotlight('molenweg 99', $this->planner());

        $this->assertCount(1, $hits);
        $this->assertStringContainsString('highlightevent=' . $event->id, $hits[0]->href);
    }

    public function test_the_spotlight_endpoint_carries_the_appointments(): void
    {
        $event = $this->onOrder(['execution_location' => 'Molenweg 99, Zwolle']);

        $groups = $this->actingAs($this->planner())->getJson('/search/global?q=' . urlencode('Molenweg 99'))->assertOk()->json('groups');
        $appointments = collect($groups)->firstWhere('group', 'Afspraken');

        $this->assertNotNull($appointments, 'the spotlight found no appointments');
        $this->assertStringContainsString('highlightevent=' . $event->id, $appointments['hits'][0]['href']);
    }

    public function test_the_spotlight_keeps_to_the_same_appointments_as_the_planner_search(): void
    {
        $mechanic = $this->userWithPermissions('event.read');
        $own = $this->onOrder(['execution_location' => 'Molenweg 99']);
        $own->addExecutingUser($mechanic->id);
        $own_far = $this->onOrder(['execution_location' => 'Molenweg 99'], ['start' => now()->addDays(30), 'end' => now()->addDays(30)->addHour()]);
        $own_far->addExecutingUser($mechanic->id);
        $this->onOrder(['execution_location' => 'Molenweg 99']);

        $hrefs = collect($this->spotlight('Molenweg 99', $mechanic))->pluck('href');

        $this->assertCount(1, $hrefs);
        $this->assertStringContainsString('highlightevent=' . $own->id, $hrefs[0]);
        $this->assertSame([$own->id], $this->found('Molenweg 99', $mechanic));
    }

    public function test_the_spotlight_shows_no_appointments_to_whoever_may_not_read_them(): void
    {
        $this->onOrder(['execution_location' => 'Molenweg 99']);

        $this->assertSame([], $this->spotlight('Molenweg 99', $this->userWithPermissions('serviceorder.read')));
    }
}

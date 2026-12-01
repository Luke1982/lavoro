<?php

namespace Tests\Feature\Quotes;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Project;
use App\Models\Quote;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\Concerns\MakesQuotes;
use Tests\TestCase;

/**
 * A project is started only from an accepted quote, once, for the quote's own
 * customer, address and contact person whatever the screen sends; the quote and
 * the werkbon made from it then belong to the project, and the timelines of the
 * quote, the project and the customer say where it came from.
 */
class QuoteToProjectTest extends TestCase
{
    use CreatesAuthenticatedUsers;
    use MakesQuotes;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->user = $this->signIn($this->admin());
    }

    public function test_an_accepted_quote_becomes_a_project_for_its_customer_address_and_contact(): void
    {
        $customer = Customer::factory()->create(['vat_number' => null, 'chamber_of_commerce_number' => null]);
        $location = Location::factory()->create(['customer_id' => $customer->id]);
        $contact = Contact::create(['first_name' => 'Petra', 'last_name' => 'de Vries']);
        $contact->customers()->attach($customer->id);
        $quote = $this->makeQuote($customer, ['location_id' => $location->id, 'contact_id' => $contact->id]);
        $this->accept($quote);

        $response = $this->post("/quotes/{$quote->id}/project", $this->projectFields());

        $project = Project::latest('id')->firstOrFail();
        $response->assertRedirect(route('projects.show', $project));
        $this->assertSame('Verbouwing', $project->title);
        $this->assertSame($customer->id, $project->customer_id);
        $this->assertSame($location->id, $project->location_id);
        $this->assertSame($contact->id, $project->contact_id);
        $this->assertSame($project->id, $quote->fresh()->project_id);
    }

    public function test_the_customer_comes_from_the_quote_never_from_the_request(): void
    {
        $quote = $this->makeQuote();
        $this->accept($quote);
        $other = Customer::factory()->create();

        $this->post("/quotes/{$quote->id}/project", $this->projectFields(['customer_id' => $other->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($quote->customer_id, Project::latest('id')->firstOrFail()->customer_id);
        $this->assertSame(0, Project::where('customer_id', $other->id)->count());
    }

    public function test_the_werkbon_made_from_the_quote_moves_into_the_project(): void
    {
        $quote = $this->makeQuote();
        $this->accept($quote, ['make_service_order' => true]);
        $order = ServiceOrder::findOrFail($quote->fresh()->service_order_id);

        $this->post("/quotes/{$quote->id}/project", $this->projectFields())->assertSessionHasNoErrors();

        $this->assertSame($quote->fresh()->project_id, $order->fresh()->project_id);
    }

    public function test_a_werkbon_already_in_another_project_stays_there(): void
    {
        $quote = $this->makeQuote();
        $this->accept($quote, ['make_service_order' => true]);
        $order = ServiceOrder::findOrFail($quote->fresh()->service_order_id);
        $elsewhere = Project::create([
            'title' => 'Ander project',
            'customer_id' => $quote->customer_id,
            'project_manager_id' => $this->user->id,
            'status' => 'Niet gestart',
        ]);
        $order->update(['project_id' => $elsewhere->id]);

        $this->post("/quotes/{$quote->id}/project", $this->projectFields())->assertSessionHasNoErrors();

        $this->assertSame($elsewhere->id, $order->fresh()->project_id);
        $this->assertNotSame($elsewhere->id, $quote->fresh()->project_id);
    }

    public function test_a_quote_that_was_not_accepted_makes_no_project(): void
    {
        $concept = $this->makeQuote();
        $this->addLine($concept);
        $sent = $this->makeQuote();
        $this->addLine($sent);
        $this->sendQuote($sent);

        $this->post("/quotes/{$concept->id}/project", $this->projectFields())->assertSessionHas('error');
        $this->post("/quotes/{$sent->id}/project", $this->projectFields())->assertSessionHas('error');

        $this->assertSame(0, Project::count());
        $this->assertNull($concept->fresh()->project_id);
        $this->assertNull($sent->fresh()->project_id);
    }

    public function test_a_quote_makes_one_project_only(): void
    {
        $quote = $this->makeQuote();
        $this->accept($quote);

        $this->post("/quotes/{$quote->id}/project", $this->projectFields())->assertSessionHasNoErrors();
        $this->post("/quotes/{$quote->id}/project", $this->projectFields(['title' => 'Tweede']))->assertSessionHas('error');

        $this->assertSame(1, Project::count());
    }

    public function test_it_takes_the_right_to_change_the_quote_and_to_make_projects(): void
    {
        $quote = $this->makeQuote();
        $this->accept($quote);

        $this->actingAs($this->userWithPermissions('quote.read', 'project.create'))
            ->postJson("/quotes/{$quote->id}/project", $this->projectFields())
            ->assertForbidden();
        $this->actingAs($this->userWithPermissions('quote.read', 'quote.update'))
            ->postJson("/quotes/{$quote->id}/project", $this->projectFields())
            ->assertForbidden();

        $this->assertSame(0, Project::count());
        $this->assertNull($quote->fresh()->project_id);
    }

    public function test_the_timelines_of_quote_project_and_customer_tell_where_it_came_from(): void
    {
        $quote = $this->makeQuote();
        $this->accept($quote);

        $this->post("/quotes/{$quote->id}/project", $this->projectFields())->assertSessionHasNoErrors();

        $project = Project::latest('id')->firstOrFail();
        $sentence = 'Project ' . $project->number . ' gemaakt van offerte';
        $this->assertSame(1, $this->trailEntries($quote, $sentence));
        $this->assertSame(1, $this->trailEntries($project, $sentence));
        $this->assertSame(1, $this->trailEntries($quote->customer, $sentence));
    }

    private function accept(Quote $quote, array $more = []): void
    {
        $this->addLine($quote, 1000, 'Unit');
        $this->post("/quotes/{$quote->id}/accept", [
            'name' => 'Jan Klant',
            'signature' => $this->signature(),
            ...$more,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Geaccepteerd', $quote->fresh()->status);
    }

    /** @return array<string, mixed> */
    private function projectFields(array $more = []): array
    {
        return [
            'title' => 'Verbouwing',
            'project_manager_id' => $this->user->id,
            'status' => 'Niet gestart',
            ...$more,
        ];
    }
}

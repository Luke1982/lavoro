<?php

namespace Tests\Feature\Offline;

use App\Domain\Offline\OfflineDay;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Event;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\User;
use Tests\Concerns\BooksAppointments;
use Tests\TestCase;

/**
 * What a phone downloads in the morning: the addresses of every werkbon its
 * mechanic is planned on today, with the keuringen and storingen on it. Nobody
 * else's work comes along, nor a cancelled appointment or tomorrow's.
 */
class OfflineDayTest extends TestCase
{
    use BooksAppointments;

    private function orderOn(Event $event): ServiceOrder
    {
        $order = ServiceOrder::factory()->create(['customer_id' => Customer::factory()->create()->id]);
        $event->serviceOrders()->attach($order->id);

        return $order;
    }

    public function test_the_day_holds_the_werkbonnen_of_todays_own_appointments_with_their_keuringen_and_storingen(): void
    {
        Product::factory()->create();
        $bas = $this->mechanic('Bas');

        $today = $this->booked($bas, '09:00', '11:00', ['no_service_order' => false]);
        $order = $this->orderOn($today);
        $asset = Asset::factory()->create(['customer_id' => $order->customer_id]);
        $job = ServiceJob::factory()->create(['asset_id' => $asset->id, 'service_order_id' => $order->id]);
        $ticket = Ticket::factory()->create(['asset_id' => $asset->id, 'service_order_id' => $order->id]);

        $this->orderOn($this->booked($this->mechanic('Piet'), '09:00', '11:00', ['no_service_order' => false]));
        $this->orderOn($this->booked($bas, '13:00', '14:00', ['no_service_order' => false, 'status' => 'Geannuleerd']));
        $this->orderOn($this->booked($bas, '09:00', '11:00', ['no_service_order' => false], days_later: 1));
        $this->travelTo($this->localAt('07:00'));

        $this->actingAs($bas)->getJson('/offline/day')
            ->assertOk()
            ->assertExactJson([
                'pages' => ['/planner', '/serviceorders/' . $order->id, '/servicejobs/' . $job->id, '/tickets/' . $ticket->id],
                'requests' => ['/api/serviceorders/' . $order->id . '/event-widget', '/api/events/' . $today->id . '/execution'],
            ]);
    }

    public function test_a_werkbon_on_two_appointments_comes_along_once(): void
    {
        $bas = $this->mechanic();
        $morning = $this->booked($bas, '09:00', '11:00', ['no_service_order' => false]);
        $afternoon = $this->booked($bas, '13:00', '15:00', ['no_service_order' => false]);
        $order = $this->orderOn($morning);
        $afternoon->serviceOrders()->attach($order->id);
        $this->travelTo($this->localAt('07:00'));

        $this->actingAs($bas)->getJson('/offline/day')
            ->assertOk()
            ->assertJsonPath('pages', ['/planner', '/serviceorders/' . $order->id])
            ->assertJsonPath('requests', [
                '/api/serviceorders/' . $order->id . '/event-widget',
                '/api/events/' . $morning->id . '/execution',
                '/api/events/' . $afternoon->id . '/execution',
            ]);
    }

    public function test_each_login_gets_its_own_corner_of_the_phone_named_without_any_id_in_it(): void
    {
        $bas = $this->mechanic('Bas');
        $piet = $this->mechanic('Piet');

        $key = OfflineDay::storeKey($bas);

        $this->assertSame($key, OfflineDay::storeKey(User::find($bas->id)));
        $this->assertNotSame($key, OfflineDay::storeKey($piet));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $key);
    }
}

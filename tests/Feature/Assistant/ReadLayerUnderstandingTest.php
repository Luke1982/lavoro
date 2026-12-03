<?php

namespace Tests\Feature\Assistant;

use App\Domain\Assistant\Reading\RecordKinds;
use App\Domain\Assistant\Reading\State;
use App\Domain\Tools\ToolCall;
use App\Domain\Tools\ToolExecutor;
use App\Domain\Tools\ToolResult;
use App\Models\Asset;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\MaintenanceContract;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\User;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The read layer meets the assistant where it guesses: a state it would rebuild
 * from dates, a name it half knows, a kind it cannot find the road to, and a
 * count of nothing it would pass on as "there are none".
 */
class ReadLayerUnderstandingTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private function read(User $user, array $arguments): ToolResult
    {
        return app(ToolExecutor::class)->run(new ToolCall('read_records', $arguments, $user));
    }

    private function machine(Customer $customer, string $brand, string $serial): Asset
    {
        $product = Product::factory()->create(['brand_id' => Brand::firstOrCreate(['name' => $brand])->id]);

        return Asset::factory()->create(['customer_id' => $customer->id, 'product_id' => $product->id, 'serial_number' => $serial]);
    }

    public function test_every_state_puts_every_record_in_exactly_one_value(): void
    {
        $customer = Customer::factory()->create();
        MaintenanceContract::factory()->create(['customer_id' => $customer->id]);
        MaintenanceContract::factory()->create(['customer_id' => $customer->id, 'start_date' => now()->addMonth()->toDateString()]);
        MaintenanceContract::factory()->create(['customer_id' => $customer->id, 'end_date' => now()->subDay()->toDateString()]);
        MaintenanceContract::factory()->create(['customer_id' => $customer->id, 'cancelled_at' => now()]);
        $this->machine($customer, 'Daikin', 'SN-1');
        $this->machine($customer, 'Daikin', 'onbekend');

        foreach (array_keys(RecordKinds::readable()) as $class) {
            foreach (State::forKind($class) as $name => $state) {
                $total = $class::query()->count();
                $counts = array_map(fn (string $value) => $state->apply($class::query(), [$value])->count(), $state->values());
                $anywhere = $state->apply($class::query(), $state->values())->count();

                $this->assertSame($total, array_sum($counts), RecordKinds::noun($class) . '.' . $name . ' misses or doubles records');
                $this->assertSame($total, $anywhere, RecordKinds::noun($class) . '.' . $name . ' leaves records out');
            }
        }
    }

    public function test_a_state_answers_what_people_call_it(): void
    {
        $running = Customer::factory()->create();
        $ended = Customer::factory()->create();
        MaintenanceContract::factory()->create(['customer_id' => $running->id, 'end_date' => null]);
        MaintenanceContract::factory()->create(['customer_id' => $ended->id, 'end_date' => now()->subMonth()->toDateString()]);

        $result = $this->read($this->admin(), ['kind' => 'klant', 'where' => [
            ['field' => 'id', 'op' => 'in', 'value' => [$running->id, $ended->id]],
            ['has' => 'maintenanceContracts', 'where' => [['field' => 'status', 'value' => 'lopend']], 'not' => true],
        ]]);

        $this->assertFalse($result->is_error, $result->toModelContent());
        $this->assertSame(1, $result->content['aantal']);
        $this->assertSame($ended->id, $result->content['records'][0]['id']);
    }

    public function test_a_half_known_name_is_read_as_the_one_that_is_there(): void
    {
        $customer = Customer::factory()->create();
        $this->machine($customer, 'Mitsubishi Electric', 'SN-2');

        $result = $this->read($this->admin(), ['kind' => 'machine', 'where' => [
            ['field' => 'customer_id', 'value' => $customer->id],
            ['field' => 'product.brand.name', 'value' => 'Mitsubishi'],
        ]]);

        $this->assertFalse($result->is_error, $result->toModelContent());
        $this->assertSame(1, $result->content['aantal']);
        $this->assertStringContainsString('Mitsubishi Electric', implode(' ', $result->content['gelezen_als']));
    }

    public function test_a_kind_named_in_has_follows_every_road_to_it(): void
    {
        $customer = Customer::factory()->create();
        $by_fault = $this->machine($customer, 'Daikin', 'SN-3');
        $by_check = $this->machine($customer, 'Daikin', 'SN-4');
        $this->machine($customer, 'Daikin', 'SN-5');
        $order = ServiceOrder::factory()->create(['customer_id' => $customer->id]);
        Ticket::factory()->create(['asset_id' => $by_fault->id, 'service_order_id' => $order->id]);
        ServiceJob::factory()->create(['asset_id' => $by_check->id, 'service_order_id' => $order->id]);

        $result = $this->read($this->admin(), ['kind' => 'machine', 'where' => [
            ['field' => 'customer_id', 'value' => $customer->id],
            ['has' => 'werkbon'],
        ]]);

        $this->assertFalse($result->is_error, $result->toModelContent());
        $this->assertSame(2, $result->content['aantal']);
        $this->assertNotEmpty($result->content['gelezen_als']);
    }

    public function test_nothing_found_says_which_condition_let_nothing_through(): void
    {
        Customer::factory()->create(['city' => 'Tiel']);

        $result = $this->read($this->admin(), ['kind' => 'klant', 'where' => [
            ['field' => 'city', 'value' => 'Tiel'],
            ['field' => 'created_at', 'op' => '<', 'value' => '2000-01-01'],
        ]]);

        $this->assertFalse($result->is_error, $result->toModelContent());
        $this->assertSame(0, $result->content['aantal']);
        $this->assertStringContainsString('Zonder één van de voorwaarden', implode(' ', $result->content['let_op']));
    }
}

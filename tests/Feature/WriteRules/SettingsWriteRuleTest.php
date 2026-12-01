<?php

namespace Tests\Feature\WriteRules;

use App\Models\EventType;
use App\Models\MaterialCategory;
use App\Models\ProductType;
use App\Models\ServiceCheck;
use App\Models\ServiceCheckGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Afspraaktypes, materiaalcategorieën, producttypes, keurpunten and their groups
 * used to be made, changed and removed by anyone logged in. Each write now asks
 * its own right: holding the other rights on the same thing changes nothing, and
 * a refusal leaves the record as it was.
 */
class SettingsWriteRuleTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private const RESOURCES = [
        'eventtypes' => ['eventtype', EventType::class],
        'materialcategories' => ['materialcategory', MaterialCategory::class],
        'producttypes' => ['producttype', ProductType::class],
        'servicechecks' => ['servicecheck', ServiceCheck::class],
        'servicecheckgroups' => ['servicecheckgroup', ServiceCheckGroup::class],
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function writes(): array
    {
        $rows = [];

        foreach (array_keys(self::RESOURCES) as $uri) {
            foreach (['create', 'update', 'delete'] as $action) {
                $rows[$uri . ' ' . $action] = [$uri, $action];
            }
        }

        return $rows;
    }

    private function existing(string $uri): Model
    {
        $class = self::RESOURCES[$uri][1];

        return match ($uri) {
            'servicechecks' => ServiceCheck::create(['name' => 'Bestaand', 'type' => 'boolean', 'order' => 1]),
            'servicecheckgroups' => ServiceCheckGroup::create(['name' => 'Bestaand', 'order' => 1]),
            default => $class::factory()->create(['name' => 'Bestaand']),
        };
    }

    private function payload(string $uri): array
    {
        $product_type_ids = in_array($uri, ['servicechecks', 'servicecheckgroups'], true)
            ? [ProductType::factory()->create(['name' => 'Type ' . uniqid()])->id]
            : null;

        return match ($uri) {
            'eventtypes' => ['name' => 'Gewijzigd', 'color' => '#ff0000'],
            'materialcategories' => ['name' => 'Gewijzigd'],
            'producttypes' => ['name' => 'Gewijzigd'],
            'servicechecks' => ['name' => 'Gewijzigd', 'type' => 'boolean', 'product_type_ids' => $product_type_ids],
            'servicecheckgroups' => ['name' => 'Gewijzigd', 'product_type_ids' => $product_type_ids],
        };
    }

    private function send(User $user, string $uri, string $action, Model $record, bool $json): TestResponse
    {
        $request = $this->actingAs($user)->from('/' . $uri);
        $method = match ($action) {
            'create' => 'post',
            'update' => 'put',
            'delete' => 'delete',
        };
        $url = $action === 'create' ? '/' . $uri : '/' . $uri . '/' . $record->getKey();
        $data = $action === 'delete' ? [] : $this->payload($uri);

        return $json ? $request->json(strtoupper($method), $url, $data) : $request->{$method}($url, $data);
    }

    #[DataProvider('writes')]
    public function test_without_the_right_for_this_write_nothing_changes(string $uri, string $action): void
    {
        [$prefix, $class] = self::RESOURCES[$uri];
        $others = array_map(
            fn (string $other) => $prefix . '.' . $other,
            array_values(array_diff(['read', 'create', 'update', 'delete'], [$action]))
        );
        $record = $this->existing($uri);
        $count = $class::count();

        $this->send($this->userWithPermissions(...$others), $uri, $action, $record, json: true)->assertForbidden();

        $this->assertSame($count, $class::count());
        $this->assertSame('Bestaand', $class::find($record->getKey())?->name);
        $this->assertFalse($class::where('name', 'Gewijzigd')->exists());
    }

    #[DataProvider('writes')]
    public function test_with_the_right_the_write_is_done(string $uri, string $action): void
    {
        [$prefix, $class] = self::RESOURCES[$uri];
        $record = $this->existing($uri);

        $this->send($this->userWithPermissions($prefix . '.' . $action), $uri, $action, $record, json: false)
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        match ($action) {
            'create' => $this->assertTrue($class::where('name', 'Gewijzigd')->exists()),
            'update' => $this->assertSame('Gewijzigd', $class::find($record->getKey())->name),
            'delete' => $this->assertNull($class::find($record->getKey())),
        };
    }
}

<?php

namespace Tests\Feature\ServiceOrders;

use App\Domain\ServiceOrders\ClosingMinimums;
use App\Models\Activity;
use App\Models\GeneralSetting;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Only an administrator sets how many photos and remarks a werkbon needs on
 * each side before it closes. All four are required and bounded, and each one
 * that changes leaves its own entry on the settings trail with the value before
 * and after.
 */
class ClosingMinimumsSettingsTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private const NONE = ['images' => 0, 'internal_images' => 0, 'remarks' => 0, 'internal_remarks' => 0];

    private int $last_activity_id;

    protected function setUp(): void
    {
        parent::setUp();

        ClosingMinimums::save(self::NONE);
        $this->last_activity_id = (int) Activity::max('id');
    }

    private function save(array $minimums)
    {
        return $this->put(route('admin.settings.serviceorder-minimums'), $minimums);
    }

    public function test_an_admin_sets_each_minimum_on_its_own(): void
    {
        $this->actingAs($this->admin());

        $this->save(['images' => 2, 'internal_images' => 1, 'remarks' => 3, 'internal_remarks' => 4])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['images' => 2, 'internal_images' => 1, 'remarks' => 3, 'internal_remarks' => 4],
            ClosingMinimums::all(),
        );
    }

    public function test_someone_who_is_not_an_admin_cannot_change_them(): void
    {
        $this->actingAs($this->userWithPermissions('serviceorder.update', 'serviceorder.read', 'serviceorder.close'));

        $this->save(['images' => 5, 'internal_images' => 5, 'remarks' => 5, 'internal_remarks' => 5])
            ->assertSessionHas('error', 'U heeft geen toestemming om deze actie uit te voeren.');

        $this->assertSame(self::NONE, ClosingMinimums::all());
    }

    public function test_a_missing_negative_or_too_large_minimum_is_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->admin());

        $this->save(['images' => -1, 'internal_images' => 51, 'remarks' => 'veel'])
            ->assertSessionHasErrors(['images', 'internal_images', 'remarks', 'internal_remarks']);

        $this->assertSame(self::NONE, ClosingMinimums::all());
    }

    public function test_an_unknown_field_is_not_stored_as_a_setting(): void
    {
        $this->actingAs($this->admin());

        $this->save([...self::NONE, 'documents' => 3])->assertSessionHasNoErrors();

        $this->assertNull(GeneralSetting::get('serviceorder_min_documents'));
    }

    public function test_each_changed_minimum_is_recorded_with_its_value_before_and_after(): void
    {
        $this->actingAs($this->admin());

        $this->save([...self::NONE, 'internal_images' => 2, 'remarks' => 1])->assertSessionHasNoErrors();

        $activities = Activity::with('fieldChanges')
            ->where('event_key', 'setting.changed')
            ->where('id', '>', $this->last_activity_id)
            ->get();
        $changes = $activities->flatMap->fieldChanges;

        $this->assertCount(2, $activities);
        $this->assertEqualsCanonicalizing(
            [['0', '2'], ['0', '1']],
            $changes->map(fn ($change) => [$change->old_value, $change->new_value])->all(),
        );
        $this->assertStringContainsString("interne foto's", $activities->pluck('description')->implode(' | '));
        $this->assertStringContainsString('opmerkingen voor de klant', $activities->pluck('description')->implode(' | '));
    }
}

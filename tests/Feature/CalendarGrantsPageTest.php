<?php

namespace Tests\Feature;

use App\Models\CalendarGrant;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * The page names both sides of every grant. A grant whose user is removed, or
 * is a super admin the customer may not see, came through with that user
 * empty and the whole page crashed on the missing name.
 */
class CalendarGrantsPageTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    public function test_grants_to_or_from_a_user_nobody_may_see_are_left_out(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $removed = User::factory()->create();
        $super_admin = User::factory()->create();
        $super_admin->roles()->attach(Role::firstOrCreate(['name' => Role::SUPERADMIN])->id);

        $kept = CalendarGrant::create(['owner_user_id' => $owner->id, 'viewer_user_id' => $viewer->id]);
        CalendarGrant::create(['owner_user_id' => $owner->id, 'viewer_user_id' => $removed->id]);
        CalendarGrant::create(['owner_user_id' => $removed->id, 'viewer_user_id' => $viewer->id]);
        CalendarGrant::create(['owner_user_id' => $owner->id, 'viewer_user_id' => $super_admin->id]);
        CalendarGrant::create(['owner_user_id' => $super_admin->id, 'viewer_user_id' => $viewer->id]);
        $removed->delete();

        $this->actingAs($this->admin())
            ->get('/admin/calendar-grants')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Admin/CalendarGrants/IndexPage')
                ->has('grants', 1)
                ->where('grants.0.id', $kept->id)
                ->where('grants.0.owner_user.name', $owner->name)
                ->where('grants.0.viewer_user.name', $viewer->name));
    }
}

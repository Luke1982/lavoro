<?php

namespace Tests\Feature\Licensing;

use App\Models\Central\LandlordUser;
use App\Models\Central\SeatPermissionRule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\SeatPermissions;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * A field seat costs less than an office seat. What makes it cheaper is what
 * it may not carry, set by us in the landlord panel: a role cannot hand a
 * field user office work, and neither can the admin role.
 */
class SeatPermissionsTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private function onSeat(string $seat_type, User $user): User
    {
        $user->update(['seat_type' => $seat_type]);
        app()->forgetScopedInstances();

        return $user->refresh()->forgetPermissions();
    }

    public function test_every_permission_has_a_rule(): void
    {
        $missing = Permission::query()->pluck('name')
            ->diff(SeatPermissionRule::on('central')->pluck('name'))
            ->values()->all();

        $this->assertSame([], $missing, 'Een nieuw recht hoort een regel te krijgen in seat_permission_rules (een centrale migratie): mag een buitendienstplaats het dragen?');
    }

    public function test_a_field_seat_does_not_get_what_it_may_not_carry(): void
    {
        $user = $this->onSeat('field', $this->userWithPermissions('quote.create', 'ticket.create'));

        $this->assertFalse($user->hasPermission('quote.create'));
        $this->assertTrue($user->hasPermission('ticket.create'));
        $this->assertNotContains('quote.create', $user->permissionNames());
    }

    public function test_an_office_seat_keeps_the_same_permission(): void
    {
        $user = $this->onSeat('office', $this->userWithPermissions('quote.create'));

        $this->assertTrue($user->hasPermission('quote.create'));
    }

    public function test_the_admin_role_does_not_count_on_a_field_seat(): void
    {
        $field = $this->onSeat('field', $this->admin());
        $office = $this->onSeat('office', $this->admin());

        $this->assertFalse($field->isAdmin());
        $this->assertFalse($field->hasPermission('quote.create'));
        $this->assertTrue($office->isAdmin());
    }

    public function test_our_super_admin_is_not_limited_by_a_seat(): void
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => Role::SUPERADMIN])->id);
        $user = $this->onSeat('field', $user);

        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->hasPermission('quote.create'));
    }

    public function test_the_landlord_switches_a_permission_for_every_customer(): void
    {
        $rule = SeatPermissionRule::on('central')->where('name', 'ticket.create')->firstOrFail();
        $landlord = LandlordUser::on('central')->firstOrCreate(
            ['email' => 'rechten@majorlabel.nl'],
            ['name' => 'Rechten', 'password' => 'geheim'],
        );

        $this->actingAs($landlord, 'landlord')
            ->put(route('landlord.seat-permission.update', $rule->id), ['field_allowed' => false, 'office_allowed' => true])
            ->assertSessionHasNoErrors();

        $user = $this->onSeat('field', $this->userWithPermissions('ticket.create'));

        $this->assertFalse($user->hasPermission('ticket.create'));
    }

    public function test_the_landlord_panel_is_closed_to_anyone_not_logged_in(): void
    {
        $rule = SeatPermissionRule::on('central')->where('name', 'ticket.create')->firstOrFail();

        $this->put(route('landlord.seat-permission.update', $rule->id), ['field_allowed' => false, 'office_allowed' => true])
            ->assertRedirect();

        $this->assertTrue($rule->refresh()->field_allowed);
    }

    /** Notifications and the project lead list ask the database, not hasPermission(); they must answer the same. */
    public function test_the_query_for_permission_holders_respects_the_seat(): void
    {
        $field = $this->onSeat('field', $this->userWithPermissions('projects.lead'));
        $office = $this->onSeat('office', $this->userWithPermissions('projects.lead'));
        $field_admin = $this->onSeat('field', $this->admin());
        $office_admin = $this->onSeat('office', $this->admin());

        $holders = User::holdingEveryPermission(['projects.lead'])->pluck('id');

        $this->assertNotContains($field->id, $holders);
        $this->assertNotContains($field_admin->id, $holders);
        $this->assertContains($office->id, $holders);
        $this->assertContains($office_admin->id, $holders);
        $this->assertEqualsCanonicalizing($holders->all(), User::canLeadProjects()->pluck('id')->all());
    }

    public function test_the_query_needs_every_permission_not_one_of_them(): void
    {
        $user = $this->onSeat('office', $this->userWithPermissions('ticket.read'));

        $this->assertContains($user->id, User::holdingEveryPermission(['ticket.read'])->pluck('id'));
        $this->assertNotContains($user->id, User::holdingEveryPermission(['ticket.read', 'quote.read'])->pluck('id'));
    }

    public function test_the_user_form_says_what_a_role_loses_on_a_field_seat(): void
    {
        $role = Role::create(['name' => 'Kantoor']);
        $role->permissions()->attach(Permission::firstOrCreate(['name' => 'quote.create'], ['label' => 'Offertes aanmaken'])->id);

        $this->assertSame(['Offertes aanmaken'], app(SeatPermissions::class)->refusedLabelsOf($role)['field']);
        $this->assertSame([], app(SeatPermissions::class)->refusedLabelsOf($role)['office']);
    }
}

<?php

namespace Tests\Feature\WriteRules;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesAuthenticatedUsers;
use Tests\TestCase;

/**
 * Bedrijven and rollen are the admin's: whoever manages users but is no admin,
 * and an admin on a field seat, change neither. Filling a role with rights is
 * the way to every other right, so that refusal matters most. The test mail
 * from technisch beheer is MajorLabel's alone, not the customer's admin's.
 */
class AdminWriteRuleTest extends TestCase
{
    use CreatesAuthenticatedUsers;

    private Company $company;

    private Role $role;

    private Permission $permission;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->company = Company::create(['name' => 'Bestaand']);
        $this->role = Role::create(['name' => 'Kantoor']);
        $this->permission = Permission::firstOrCreate(['name' => 'quote.create'], ['label' => 'Offertes aanmaken']);
    }

    private function onSeat(string $seat_type, User $user): User
    {
        $user->update(['seat_type' => $seat_type]);
        app()->forgetScopedInstances();

        return $user->refresh()->forgetPermissions();
    }

    /** @return array<int, array{0: string, 1: string, 2: array<string, mixed>}> */
    private function adminWrites(User $user): array
    {
        $company = '/companies/' . $this->company->id;

        return [
            ['POST', '/companies', ['name' => 'Nieuw']],
            ['PUT', $company, ['name' => 'Gewijzigd']],
            ['PATCH', $company . '/inline', ['name' => 'Gewijzigd']],
            ['POST', $company . '/logo', ['logo' => UploadedFile::fake()->image('logo.png')]],
            ['POST', $company . '/logo-negative', ['logo_negative' => UploadedFile::fake()->image('logo.png')]],
            ['DELETE', $company, []],
            ['POST', '/roles', ['name' => 'Alles']],
            ['PUT', '/roles/' . $this->role->id, ['user_ids' => [$user->id], 'permission_ids' => [$this->permission->id]]],
        ];
    }

    private function assertEveryAdminWriteIsRefused(User $user): void
    {
        $companies = Company::count();

        foreach ($this->adminWrites($user) as [$method, $url, $data]) {
            $this->actingAs($user)->json($method, $url, $data)->assertForbidden();
        }

        $this->company->refresh();
        $this->assertSame('Bestaand', $this->company->name);
        $this->assertNull($this->company->logo_path);
        $this->assertNull($this->company->logo_negative_path);
        $this->assertSame($companies, Company::count());
        $this->assertFalse(Role::where('name', 'Alles')->exists());
        $this->assertSame(0, $this->role->permissions()->count());
        $this->assertSame(0, $this->role->users()->count());
    }

    public function test_whoever_manages_users_without_being_admin_changes_no_company_or_role(): void
    {
        $this->assertEveryAdminWriteIsRefused($this->userWithPermissions('user.create', 'user.update', 'user.assign_roles'));
    }

    public function test_an_admin_on_a_field_seat_changes_no_company_or_role(): void
    {
        $this->assertEveryAdminWriteIsRefused($this->onSeat('field', $this->admin()));
    }

    public function test_an_admin_on_an_office_seat_changes_companies_and_fills_roles(): void
    {
        $admin = $this->onSeat('office', $this->admin());

        $this->actingAs($admin)->from('/companies')->put('/companies/' . $this->company->id, ['name' => 'Gewijzigd'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->from('/roles')->put('/roles/' . $this->role->id, ['user_ids' => [$admin->id], 'permission_ids' => [$this->permission->id]])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->from('/companies')->delete('/companies/' . $this->company->id)
            ->assertSessionHasNoErrors();

        $this->assertSame([$this->permission->id], $this->role->permissions()->pluck('permissions.id')->all());
        $this->assertSame([$admin->id], $this->role->users()->pluck('users.id')->all());
        $this->assertModelMissing($this->company);
    }

    public function test_the_test_mail_is_refused_to_the_customers_admin(): void
    {
        Mail::fake();

        $this->actingAs($this->onSeat('office', $this->admin()))
            ->postJson('/technical-management/test-mail', ['email' => 'test@example.test'])
            ->assertForbidden();

        Mail::assertNothingSent();
    }
}

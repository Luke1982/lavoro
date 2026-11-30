<?php

namespace App\Support;

use App\Models\Central\SeatPermissionRule;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * What a field seat and an office seat may carry, read from the landlord
 * database once per request or job. The same for every customer, so nothing
 * here is tenant state.
 *
 * A permission without a rule is allowed everywhere: a new permission must not
 * lock everyone out before we have looked at it, and SeatPermissionsTest fails
 * until it has a rule. A user without a seat type is not limited either.
 */
class SeatPermissions
{
    public const SEAT_TYPES = ['field', 'office'];

    /** @var Collection<string, SeatPermissionRule>|null */
    private ?Collection $rules = null;

    public function allows(?string $seat_type, string $name): bool
    {
        $rule = $this->rules()->get($name);

        return match ($seat_type) {
            'field' => $rule?->field_allowed ?? true,
            'office' => $rule?->office_allowed ?? true,
            default => true,
        };
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    public function filter(?string $seat_type, array $names): array
    {
        return array_values(array_filter($names, fn (string $name) => $this->allows($seat_type, $name)));
    }

    /**
     * The seat types that may not carry one or more of these permissions.
     *
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    public function refusing(array $names): array
    {
        return array_values(array_filter(
            self::SEAT_TYPES,
            fn (string $seat_type) => count($this->filter($seat_type, $names)) < count($names),
        ));
    }

    /**
     * Per seat type, the names of every permission it may not carry.
     *
     * @return array<string, array<int, string>>
     */
    public function refusedNames(): array
    {
        $names = $this->rules()->keys()->all();

        return collect(self::SEAT_TYPES)
            ->mapWithKeys(fn (string $seat_type) => [$seat_type => array_values(array_diff($names, $this->filter($seat_type, $names)))])
            ->all();
    }

    /**
     * Per seat type, what a user on it does not get from this role: the labels
     * of the refused permissions, led by the admin role itself when that is
     * refused.
     *
     * @return array<string, array<int, string>>
     */
    public function refusedLabelsOf(Role $role): array
    {
        $permissions = $role->relationLoaded('permissions') ? $role->permissions : $role->permissions()->get();

        return collect(self::SEAT_TYPES)->mapWithKeys(fn (string $seat_type) => [$seat_type => [
            ...($role->name === SeatPermissionRule::ADMIN && !$this->allows($seat_type, SeatPermissionRule::ADMIN)
                ? [$this->rules()->get(SeatPermissionRule::ADMIN)->label]
                : []),
            ...$permissions->reject(fn ($permission) => $this->allows($seat_type, $permission->name))
                ->pluck('label')->sort()->values()->all(),
        ]])->all();
    }

    /** @return Collection<string, SeatPermissionRule> */
    private function rules(): Collection
    {
        return $this->rules ??= SeatPermissionRule::on('central')
            ->get(['name', 'label', 'field_allowed', 'office_allowed'])
            ->keyBy('name');
    }
}

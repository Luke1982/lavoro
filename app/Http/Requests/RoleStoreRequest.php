<?php

namespace App\Http\Requests;

use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Making a role. The name of our own role is forbidden, in any spelling: without
 * that a customer's admin creates a role 'superadmin' (or 'SuperAdmin', which the
 * database takes for the same name) themselves and has everything, because the
 * gate looks at the name.
 *
 * @method \App\Models\User|null user(string $guard = null)
 */
class RoleStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', Role::class);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:roles,name',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (is_string($value) && Role::isSuperAdminName($value)) {
                        $fail('Deze naam is gereserveerd. Kies een andere naam voor de rol.');
                    }
                },
            ],
        ];
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Enums\Scope;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Role and region rules shared by inviting and updating staff. Who may act at all
 * is decided by UserPolicy on the route.
 */
class StaffAccessRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var User $actor */
            $actor = $this->user('web');
            $role = Role::findOrFail($this->integer('role_id'));

            if ($actor->role === null || ! $role->isWithin($actor->role)) {
                $validator->errors()->add('role_id', __('You can only give a role with no more access than your own.'));
            }

            if ($role->scope !== Scope::All && ! $this->filled('region_id')) {
                $validator->errors()->add('region_id', __('Choose a region for this role.'));
            }

            if ($actor->role?->scope !== Scope::All && $this->integer('region_id') !== $actor->region_id) {
                $validator->errors()->add('region_id', __('You can only add staff to your own region.'));
            }
        }];
    }
}

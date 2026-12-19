<?php

namespace App\Actions\Roles;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Role;

class SaveRole
{
    /**
     * Creates a role, or updates $role when given.
     *
     * @param  array<string, mixed>  $data  validated: name, description, scope, permissions
     */
    public function handle(array $data, ?Role $role = null): Role
    {
        $role ??= new Role;
        $before = $role->exists ? $role->only(['name', 'description', 'scope', 'permissions']) : null;

        $role->fill($data)->save();

        AuditLog::record(
            $before ? AuditAction::RoleUpdated : AuditAction::RoleCreated,
            $role,
            $before,
            $role->only(['name', 'description', 'scope', 'permissions']),
        );

        return $role;
    }
}

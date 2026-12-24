<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\Scope;
use App\Models\Role;
use App\Models\User;

/**
 * Roles apply company-wide, so only all-region staff with Manage on
 * "Staff & roles" may change them, and never their own role, the Owner role or
 * one with more access than theirs.
 */
class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAccess(Area::Staff);
    }

    public function create(User $actor): bool
    {
        return $actor->canAccess(Area::Staff, AccessLevel::Manage)
            && $actor->role?->scope === Scope::All;
    }

    public function update(User $actor, Role $role): bool
    {
        return $this->create($actor)
            && ! $role->is_owner
            && $role->id !== $actor->role_id
            && $actor->role !== null && $role->isWithin($actor->role);
    }

    public function delete(User $actor, Role $role): bool
    {
        return $this->update($actor, $role) && ! $role->users()->exists();
    }
}

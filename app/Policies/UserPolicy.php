<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Models\User;

/**
 * Who may see and change staff accounts.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAccess(Area::Staff);
    }

    public function create(User $actor): bool
    {
        return $actor->canAccess(Area::Staff, AccessLevel::Manage);
    }

    /**
     * Nobody changes their own access, staff outside their region, or someone
     * with more access than they have. Only owners change owners.
     */
    public function update(User $actor, User $staff): bool
    {
        return $this->create($actor)
            && $actor->isNot($staff)
            && ($staff->role === null || ($actor->role !== null && $staff->role->isWithin($actor->role)))
            && $staff->isVisibleTo($actor);
    }
}

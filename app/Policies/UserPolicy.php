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
     * Nobody changes their own access, staff outside their region, or an owner
     * unless they are an owner themselves.
     */
    public function update(User $actor, User $staff): bool
    {
        return $this->create($actor)
            && $actor->isNot($staff)
            && (! $staff->isOwner() || $actor->isOwner())
            && User::visibleTo($actor)->whereKey($staff->id)->exists();
    }
}

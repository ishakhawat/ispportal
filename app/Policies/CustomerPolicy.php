<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Models\Customer;
use App\Models\User;

/**
 * Customers need the Customers permission, and each one must be inside the
 * staff member's scope: their region, or their own sales for resellers.
 */
class CustomerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAccess(Area::Customers);
    }

    public function view(User $actor, Customer $customer): bool
    {
        return $this->viewAny($actor) && $customer->isVisibleTo($actor);
    }

    public function create(User $actor): bool
    {
        return $actor->canAccess(Area::Customers, AccessLevel::Manage);
    }

    public function update(User $actor, Customer $customer): bool
    {
        return $this->create($actor) && $customer->isVisibleTo($actor);
    }

    /** The portal changes the customer and shows their bills, so it takes the rights for both. */
    public function openPortal(User $actor, Customer $customer): bool
    {
        return $this->update($actor, $customer) && $actor->canAccess(Area::Billing);
    }
}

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
        return $this->viewAny($actor) && $this->inScope($actor, $customer);
    }

    public function create(User $actor): bool
    {
        return $actor->canAccess(Area::Customers, AccessLevel::Manage);
    }

    public function update(User $actor, Customer $customer): bool
    {
        return $this->create($actor) && $this->inScope($actor, $customer);
    }

    private function inScope(User $actor, Customer $customer): bool
    {
        return Customer::visibleTo($actor)->whereKey($customer->id)->exists();
    }
}

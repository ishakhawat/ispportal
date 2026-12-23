<?php

namespace App\Policies;

use App\Enums\AccessLevel;
use App\Enums\ApprovalAction;
use App\Models\Approval;
use App\Models\User;

class ApprovalPolicy
{
    public function viewAny(User $actor): bool
    {
        return collect(ApprovalAction::cases())->contains(fn (ApprovalAction $action) => $actor->canAccess($action->area(), AccessLevel::Manage));
    }

    /** Never the person who asked. */
    public function approve(User $actor, Approval $approval): bool
    {
        return $actor->id !== $approval->requested_by && $this->decline($actor, $approval);
    }

    /** The person who asked may take their own request back. */
    public function decline(User $actor, Approval $approval): bool
    {
        return Approval::visibleTo($actor)->whereKey($approval->id)->exists();
    }
}

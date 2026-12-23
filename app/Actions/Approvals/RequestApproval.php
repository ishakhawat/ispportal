<?php

namespace App\Actions\Approvals;

use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Models\Approval;
use App\Models\Checkout;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Asks for a second person's yes. When no other active staff member could give it,
 * the request is approved at once and the log says so: a company with one
 * manager would otherwise be locked out of its own prices.
 */
class RequestApproval
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function handle(ApprovalAction $action, Package|Checkout|User $subject, User $by, array $before, array $after): Approval
    {
        return DB::transaction(function () use ($action, $subject, $by, $before, $after) {
            // Locked first here and in DecideApproval, so a request cannot be replaced while someone approves it.
            $subject->newQuery()->lockForUpdate()->findOrFail($subject->id);
            $open = Approval::query()->whereMorphedTo('subject', $subject)->where('action', $action)->where('status', ApprovalStatus::Waiting)->first();

            // Compared loosely: MySQL returns JSON keys in its own order.
            if ($open && $open->after == $after) {
                return $open;
            }

            // A changed request is a new one: nobody approves a number they have not seen.
            $open?->update(['status' => ApprovalStatus::Withdrawn, 'decided_by' => $by->id, 'decided_at' => now()]);

            $approval = Approval::query()->create([
                'action' => $action,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->id,
                'before' => $before,
                'after' => $after,
                'status' => ApprovalStatus::Waiting,
                'requested_by' => $by->id,
            ]);
            $approval->log(AuditAction::ApprovalRequested, $by);

            $others = User::query()->where('is_active', true)->whereKeyNot($by->id)->with('role')->get();

            if (! $others->contains(fn (User $other) => $other->can('approve', $approval))) {
                $approval->update(['status' => ApprovalStatus::Approved, 'decided_by' => $by->id, 'decided_at' => now()]);
                $approval->log(AuditAction::ApprovalNotNeeded, $by);
            }

            return $approval;
        });
    }
}

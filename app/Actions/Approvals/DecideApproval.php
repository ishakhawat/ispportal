<?php

namespace App\Actions\Approvals;

use App\Actions\Customers\ChangeManyCustomers;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves or declines a request; the person who asked withdraws it instead. An
 * approved price is set here and an approved change to many customers is queued. An approved
 * refund only opens RecordRefund.
 */
class DecideApproval
{
    public function __construct(private ChangeManyCustomers $many) {}

    /**
     * @throws ValidationException when it was already decided or replaced
     */
    public function handle(Approval $approval, User $by, bool $approve): Approval
    {
        return DB::transaction(function () use ($approval, $by, $approve) {
            $approval->subject()->lockForUpdate()->first();
            $approval = Approval::query()->lockForUpdate()->findOrFail($approval->id);

            if ($approval->status !== ApprovalStatus::Waiting) {
                throw ValidationException::withMessages(['approval' => __('This request was already answered or replaced by a newer one.')]);
            }

            [$status, $logged] = match (true) {
                $approve => [ApprovalStatus::Approved, AuditAction::ApprovalGranted],
                $approval->requested_by === $by->id => [ApprovalStatus::Withdrawn, AuditAction::ApprovalWithdrawn],
                default => [ApprovalStatus::Declined, AuditAction::ApprovalDeclined],
            };
            $approval->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now()]);

            if ($approve) {
                match ($approval->action) {
                    ApprovalAction::PriceChange => $approval->subject->update($approval->after),
                    ApprovalAction::Refund => null,
                    default => $this->many->queue($approval->action, $approval->after, $approval->requester),
                };
            }

            $approval->log($logged, $by);

            return $approval;
        });
    }
}

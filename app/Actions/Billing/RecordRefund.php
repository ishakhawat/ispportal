<?php

namespace App\Actions\Billing;

use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\CheckoutStatus;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Checkout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Notes that staff sent an online payment back in the gateway's merchant panel.
 * It moves no money itself.
 */
class RecordRefund
{
    /**
     * @throws ValidationException when nothing is due back, or a second person has not approved a large one
     */
    public function handle(Checkout $checkout, string $reference, User $by): Checkout
    {
        return DB::transaction(function () use ($checkout, $reference, $by) {
            $checkout = Checkout::query()->lockForUpdate()->findOrFail($checkout->id);

            if ($checkout->status !== CheckoutStatus::RefundDue) {
                throw ValidationException::withMessages(['reference' => __('This payment has no refund due.')]);
            }

            if ($checkout->refundNeedsApproval() && Approval::latestFor($checkout, ApprovalAction::Refund)?->status !== ApprovalStatus::Approved) {
                throw ValidationException::withMessages(['reference' => __('A second person must approve this refund first.')]);
            }

            $checkout->update([
                'status' => CheckoutStatus::Refunded,
                'refund_reference' => $reference,
                'refunded_by' => $by->id,
                'refunded_at' => now(),
            ]);

            AuditLog::record(AuditAction::RefundRecorded, $checkout->customer, null, [
                'invoice' => $checkout->invoice->number,
                'amount' => $checkout->amount,
                'method' => $checkout->gateway->value,
                'reference' => $reference,
            ], $by);

            return $checkout;
        });
    }
}

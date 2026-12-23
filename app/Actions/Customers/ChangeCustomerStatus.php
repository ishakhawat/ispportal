<?php

namespace App\Actions\Customers;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Suspends an active customer for staff, or restores one staff suspended. A payment
 * does not undo it, unlike a suspension for an unpaid bill (BillingAccess), which is
 * left alone here: restoring that one would only bring a second late fee.
 */
class ChangeCustomerStatus
{
    public function __construct(private SyncRadiusLogin $radius) {}

    /** @param  CustomerStatus  $to  Suspended or Active */
    public function handle(Customer $customer, CustomerStatus $to, string $reason, User $by): void
    {
        $from = $to === CustomerStatus::Suspended ? CustomerStatus::Active : CustomerStatus::Suspended;

        DB::transaction(function () use ($customer, $from, $to, $reason, $by) {
            // Read again: it may have changed since the list was made.
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($customer->status !== $from || $customer->suspended_unpaid) {
                return;
            }

            $customer->forceFill(['status' => $to])->save();
            $this->radius->handle($customer);

            AuditLog::record(AuditAction::CustomerUpdated, $customer, ['status' => $from->value], ['status' => $to->value, 'reason' => $reason], $by);
        });
    }
}

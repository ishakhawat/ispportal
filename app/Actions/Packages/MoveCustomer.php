<?php

namespace App\Actions\Packages;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Moves a customer because the company is replacing their package. The speed changes
 * now and the price on their next bill. Unlike an upgrade they asked for, nothing is
 * charged for days already billed.
 */
class MoveCustomer
{
    public function __construct(private SyncRadiusLogin $radius) {}

    public function handle(Customer $customer, int $fromId, Package $to, string $reason, User $by): void
    {
        DB::transaction(function () use ($customer, $fromId, $to, $reason, $by) {
            // Read again: they may have changed package or region since the list was made.
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($customer->package_id !== $fromId || ! $to->isOfferedIn($customer->region_id)) {
                return;
            }

            $old = $customer->package->name;
            $customer->package()->associate($to)->save();
            $this->radius->handle($customer);

            AuditLog::record(AuditAction::CustomerUpdated, $customer, ['package' => $old], ['package' => $to->name, 'reason' => $reason], $by);
        });
    }
}

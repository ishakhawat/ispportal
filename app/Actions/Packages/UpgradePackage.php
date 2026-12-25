<?php

namespace App\Actions\Packages;

use App\Actions\Billing\AddProratedCharge;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Package;
use App\Support\StaffVisit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A customer moving themselves to a dearer package: the new speed starts now
 * and the difference for days already billed goes on the next bill. Cheaper
 * packages are refused here, whatever the page showed; only staff change those.
 */
class UpgradePackage
{
    public function __construct(private AddProratedCharge $charge, private SyncRadiusLogin $radius) {}

    public function handle(Customer $customer, Package $new): void
    {
        DB::transaction(function () use ($customer, $new) {
            // Locked and read again: a double click must not charge twice.
            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $old = $customer->package;

            if ($customer->status !== CustomerStatus::Active || ! Package::query()->upgradesFor($customer)->whereKey($new->id)->exists()) {
                throw ValidationException::withMessages(['package' => __('You cannot switch to this package yourself. Call us and we will help.')]);
            }

            $customer->package()->associate($new)->save();
            $this->charge->upgrade($customer, $old, $new);
            $this->radius->handle($customer);

            AuditLog::record(AuditAction::PackageUpgraded, $customer, ['package' => $old->name], [
                'package' => $new->name,
                'by' => StaffVisit::by(),
            ]);
        });
    }
}

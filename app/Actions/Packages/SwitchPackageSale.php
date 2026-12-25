<?php

namespace App\Actions\Packages;

use App\Enums\AuditAction;
use App\Enums\PackageStatus;
use App\Models\AuditLog;
use App\Models\Package;
use Illuminate\Support\Facades\DB;

class SwitchPackageSale
{
    /**
     * Puts a package on sale or hides it. Customers already on it keep it. False for
     * an archived one: bringing it back is a decision for its own page.
     */
    public function handle(Package $package, bool $onSale): bool
    {
        return DB::transaction(function () use ($package, $onSale) {
            // Read again under a lock: a colleague may archive it at the same moment.
            $package = Package::query()->lockForUpdate()->findOrFail($package->id);
            $status = $onSale ? PackageStatus::Active : PackageStatus::Hidden;

            if ($package->status === PackageStatus::Archived) {
                return false;
            }

            if ($package->status !== $status) {
                $before = ['status' => $package->status->value];
                $package->update(['status' => $status]);
                AuditLog::record(AuditAction::PackageUpdated, $package, $before, ['status' => $status->value]);
            }

            return true;
        });
    }
}

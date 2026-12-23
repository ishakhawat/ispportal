<?php

namespace App\Actions\Packages;

use App\Actions\Approvals\RequestApproval;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use LogicException;

class SavePackage
{
    private const PRICES = ['price', 'reseller_price'];

    public function __construct(private SyncRadiusLogin $radius, private RequestApproval $approval) {}

    /**
     * Creates a package, or updates $package when given, and logs the change. A new
     * price on an existing package waits for a second person; the rest is saved now.
     *
     * @param  array<string, mixed>  $values  from SavePackageRequest::values()
     * @param  list<int>  $regionIds  empty means every region
     * @param  User|null  $by  who asks for the new price
     */
    public function handle(array $values, array $regionIds, ?Package $package = null, ?User $by = null): Package
    {
        return DB::transaction(function () use ($values, $regionIds, $package, $by) {
            $package ??= new Package;
            $before = $package->exists ? $this->snapshot($package) : null;

            if ($before && $this->priceMustWait($package, Arr::only($values, self::PRICES), $by)) {
                $values = Arr::except($values, self::PRICES);
            }

            $package->fill($values)->save();
            $package->regions()->sync($regionIds);

            if ($before) {
                $this->radius->updateSpeed($package);
            }

            AuditLog::record(
                $before ? AuditAction::PackageUpdated : AuditAction::PackageCreated,
                $package,
                $before,
                $this->snapshot($package->load('regions')),
            );

            return $package;
        });
    }

    /**
     * @param  array<string, int|null>  $prices
     */
    private function priceMustWait(Package $package, array $prices, ?User $by): bool
    {
        $now = $package->only(array_keys($prices));

        if ($prices === $now) {
            return false;
        }

        $by ?? throw new LogicException('A new price needs the staff member who asks for it.');

        return $this->approval->handle(ApprovalAction::PriceChange, $package, $by, $now, $prices)->status === ApprovalStatus::Waiting;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Package $package): array
    {
        return [
            ...collect($package->attributesToArray())->except(['id', 'created_at', 'updated_at'])->all(),
            'regions' => $package->regions->isEmpty() ? __('All regions') : $package->regions->pluck('name')->sort()->implode(', '),
        ];
    }
}

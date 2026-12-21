<?php

namespace App\Actions\Packages;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Package;
use Illuminate\Support\Facades\DB;

class SavePackage
{
    public function __construct(private SyncRadiusLogin $radius) {}

    /**
     * Creates a package, or updates $package when given, and logs the change.
     *
     * @param  array<string, mixed>  $values  from SavePackageRequest::values()
     * @param  list<int>  $regionIds  empty means every region
     */
    public function handle(array $values, array $regionIds, ?Package $package = null): Package
    {
        return DB::transaction(function () use ($values, $regionIds, $package) {
            $package ??= new Package;
            $before = $package->exists ? $this->snapshot($package) : null;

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

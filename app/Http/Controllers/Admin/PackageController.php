<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Packages\BuildRateLimit;
use App\Actions\Packages\SavePackage;
use App\Enums\AfterLimit;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePackageRequest;
use App\Models\Package;
use App\Models\Region;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $currency = $this->settings->currency();

        // Active first, archived last; then slowest to fastest.
        $packages = Package::query()
            ->orderByRaw('case status when ? then 0 when ? then 1 else 2 end', [PackageStatus::Active->value, PackageStatus::Hidden->value])
            ->orderBy('download_kbps')
            ->orderBy('name')
            // Counted inside the viewer's scope, so regional staff see their own numbers.
            ->withCount(['customers' => fn ($query) => $query->visibleTo($actor)])
            ->get()
            ->map(fn (Package $package) => [
                'id' => $package->id,
                'name' => $package->name,
                'type' => $package->type->label(),
                'status' => ['label' => $package->status->label(), 'tone' => $package->status->tone()],
                'speed' => $this->mbps($package->download_kbps).' / '.$this->mbps($package->upload_kbps),
                'burst' => $package->burst_kbps ? __(':speed for :seconds s', ['speed' => $this->mbps($package->burst_kbps), 'seconds' => $package->burst_seconds]) : null,
                'price' => Money::format($package->price, $currency),
                'customers' => (int) $package->getAttribute('customers_count'),
                'night_boost' => $package->night_boost
                    ? $package->night_speed?->value.'× · '.substr((string) $package->night_start, 0, 5).'–'.substr((string) $package->night_end, 0, 5)
                    : null,
            ]);

        return Inertia::render('admin/packages/Index', [
            'packages' => $packages,
            'canManage' => Gate::allows('manage-packages'),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(SavePackageRequest $request, SavePackage $save): RedirectResponse
    {
        $package = $save->handle($request->values(), $request->regionIds());

        return $this->saved($package, __('Package :name created.', ['name' => $package->name]));
    }

    public function edit(Package $package): Response
    {
        return $this->form($package);
    }

    public function update(SavePackageRequest $request, Package $package, SavePackage $save): RedirectResponse
    {
        $save->handle($request->values(), $request->regionIds(), $package);

        return $this->saved($package, __('Package :name saved.', ['name' => $package->name]));
    }

    private function form(?Package $package): Response
    {
        $rateLimit = app(BuildRateLimit::class);

        return Inertia::render('admin/packages/Edit', [
            'package' => $package ? [
                'id' => $package->id,
                'name' => $package->name,
                'type' => $package->type->value,
                'status' => $package->status->value,
                'download_mbps' => intdiv($package->download_kbps, 1000),
                'upload_mbps' => intdiv($package->upload_kbps, 1000),
                'burst_mbps' => $package->burst_kbps ? intdiv($package->burst_kbps, 1000) : null,
                'burst_seconds' => $package->burst_seconds,
                'night_boost' => $package->night_boost,
                'night_start' => $package->night_start ? substr($package->night_start, 0, 5) : null,
                'night_end' => $package->night_end ? substr($package->night_end, 0, 5) : null,
                'night_speed' => $package->night_speed?->value,
                'night_days' => $package->night_days?->value,
                'price' => Money::toDecimal($package->price),
                'reseller_price' => $package->reseller_price === null ? null : Money::toDecimal($package->reseller_price),
                'fair_use_gb' => $package->fair_use_gb,
                'after_limit' => $package->after_limit?->value,
                'self_upgrade' => $package->self_upgrade,
                'regions' => $package->regions()->pluck('regions.id')->map(fn ($id) => (string) $id)->all(),
                // What RADIUS sends the router in each state, built by the one Action the network code uses.
                'rate_limits' => array_filter([
                    'normal' => $rateLimit->handle($package),
                    'boosted' => $package->night_boost ? $rateLimit->handle($package, boosted: true) : null,
                    'over_fair_use' => $package->fair_use_gb && $package->after_limit !== AfterLimit::NotifyOnly ? $rateLimit->handle($package, overFairUse: true) : null,
                ]),
            ] : null,
            'types' => PackageType::options(),
            'statuses' => PackageStatus::options(),
            'speeds' => BoostSpeed::options(),
            'nights' => BoostNights::options(),
            'afterLimits' => AfterLimit::options(),
            'regions' => Region::orderBy('name')->get(['id', 'name'])->map(fn (Region $r) => ['value' => (string) $r->id, 'label' => $r->name]),
            'currencySymbol' => $this->settings->currency()->symbol(),
            'canManage' => Gate::allows('manage-packages'),
        ]);
    }

    private function saved(Package $package, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.packages.edit', $package);
    }

    private function mbps(int $kbps): string
    {
        return $kbps % 1000 === 0 ? intdiv($kbps, 1000).'M' : round($kbps / 1000, 1).'M';
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Customers\ChangeManyCustomers;
use App\Actions\Packages\BuildRateLimit;
use App\Actions\Packages\SavePackage;
use App\Enums\AfterLimit;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MoveCustomersRequest;
use App\Http\Requests\Admin\SavePackageRequest;
use App\Models\Approval;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Region;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    public function __construct(private readonly Settings $settings, private readonly BuildRateLimit $rateLimit) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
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
                'speed' => Package::mbps($package->download_kbps).' / '.Package::mbps($package->upload_kbps),
                'burst' => $package->burst_kbps ? __(':speed for :seconds s', ['speed' => Package::mbps($package->burst_kbps), 'seconds' => $package->burst_seconds]) : null,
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
        return $this->form(null, null);
    }

    public function store(SavePackageRequest $request, SavePackage $save): RedirectResponse
    {
        $package = $save->handle($request->values(), $request->regionIds());

        return $this->saved($package, __('Package :name created.', ['name' => $package->name]));
    }

    public function edit(Request $request, Package $package): Response
    {
        return $this->form($package, $request->user('web'));
    }

    public function update(SavePackageRequest $request, Package $package, SavePackage $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $save->handle($request->values(), $request->regionIds(), $package, $actor);

        return $this->saved($package, $request->values()['price'] === $package->price && $request->values()['reseller_price'] === $package->reseller_price
            ? __('Package :name saved.', ['name' => $package->name])
            : __('Package :name saved. The new price waits for a second person.', ['name' => $package->name]));
    }

    /** Moves the package's customers whom this staff member may see to another package. */
    public function move(MoveCustomersRequest $request, Package $package, ChangeManyCustomers $change): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $to = Package::query()->with('regions:id')->whereKey($request->validated('package_id'))->firstOrFail();
        /** @var list<int> $ids */
        $ids = $package->customers()->visibleTo($actor)
            ->when($to->regions->isNotEmpty(), fn ($query) => $query->whereIn('region_id', $to->regions->modelKeys()))
            ->orderBy('id')->pluck('id')->all();

        if ($ids === []) {
            return back()->withErrors(['package_id' => __('None of these customers can move to :package.', ['package' => $to->name])]);
        }

        $done = $change->handle(
            ApprovalAction::BulkMove, $package, $ids,
            ['package' => $package->name, 'price' => $package->price],
            ['package' => $to->name, 'price' => $to->price, 'reason' => $request->validated('reason'), 'from_id' => $package->id, 'to_id' => $to->id],
            $actor,
        );
        $words = ['count' => number_format(count($ids)).' '.str('customer')->plural(count($ids)), 'package' => $to->name];

        return $this->saved($package, match (true) {
            ! $done => __('Asked for approval to move :count to :package.', $words),
            count($ids) > ChangeManyCustomers::WITHOUT_APPROVAL => __('Moving :count to :package. This takes a few minutes.', $words),
            default => __(':count moved to :package.', $words),
        });
    }

    /**
     * What the "move its customers" window needs, or null when this role may not
     * move them or there is no one to move.
     *
     * @return array<string, mixed>|null
     */
    private function moving(Package $package, User $actor): ?array
    {
        if (! $actor->can('manage-packages') || ! $actor->can('create', Customer::class)) {
            return null;
        }

        /** @var Collection<int, int> $perRegion */
        $perRegion = $package->customers()->visibleTo($actor)->toBase()
            ->selectRaw('region_id, count(*) as total')->groupBy('region_id')->pluck('total', 'region_id')->map(fn ($total) => (int) $total);

        if ($perRegion->isEmpty()) {
            return null;
        }

        $waiting = Approval::latestFor($package, ApprovalAction::BulkMove);

        return [
            'customers' => $perRegion->sum(),
            'limit' => ChangeManyCustomers::WITHOUT_APPROVAL,
            'waiting' => $waiting?->status === ApprovalStatus::Waiting
                ? __(':name asked to move :count customers to :package. It waits for a second person.', ['name' => $waiting->requester->name, 'count' => number_format($waiting->after['customers']), 'package' => $waiting->after['package']])
                : null,
            'packages' => Package::query()->whereKeyNot($package->id)->where('status', '!=', PackageStatus::Archived)
                ->with('regions:id')->orderBy('download_kbps')->orderBy('name')->get()
                ->map(fn (Package $to) => [
                    'value' => (string) $to->id,
                    'label' => $to->name.' · '.Money::format($to->price, $this->settings->currency()),
                    // Those in a region where it is not offered stay.
                    'customers' => $to->regions->isEmpty() ? $perRegion->sum() : $perRegion->only($to->regions->modelKeys())->sum(),
                ])
                ->where('customers', '>', 0)->values(),
        ];
    }

    private function form(?Package $package, ?User $actor): Response
    {
        $approval = $package ? Approval::latestFor($package, ApprovalAction::PriceChange) : null;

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
                    'normal' => $this->rateLimit->handle($package),
                    'boosted' => $package->night_boost ? $this->rateLimit->handle($package, boosted: true) : null,
                    'over_fair_use' => $package->fair_use_gb && $package->after_limit !== AfterLimit::NotifyOnly ? $this->rateLimit->handle($package, overFairUse: true) : null,
                ]),
            ] : null,
            'waitingPrice' => $approval?->status === ApprovalStatus::Waiting ? [
                'now' => $this->prices($approval->before),
                'new' => $this->prices($approval->after),
                'by' => $approval->requester->name,
            ] : null,
            'move' => $package && $actor ? $this->moving($package, $actor) : null,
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

    /** @param  array<string, mixed>  $prices  in paisa */
    private function prices(array $prices): string
    {
        $currency = $this->settings->currency();
        $price = Money::format((int) $prices['price'], $currency);

        return isset($prices['reseller_price'])
            ? __(':price (reseller :reseller)', ['price' => $price, 'reseller' => Money::format((int) $prices['reseller_price'], $currency)])
            : $price;
    }

    private function saved(Package $package, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.packages.edit', $package);
    }
}

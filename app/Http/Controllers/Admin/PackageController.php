<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Customers\ChangeManyCustomers;
use App\Actions\Packages\BuildRateLimit;
use App\Actions\Packages\SavePackage;
use App\Actions\Packages\SwitchPackageSale;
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
use Illuminate\Support\Carbon;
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

        // The only kind of approval that is about a price, and at most one waits per package.
        $newPrices = Approval::query()->where('action', ApprovalAction::PriceChange)->where('status', ApprovalStatus::Waiting)->get()->keyBy('subject_id');

        $packages = Package::query()
            ->with('regions:id,name')
            ->orderBy('download_kbps')
            ->orderBy('price')
            // Counted inside the viewer's scope, so regional staff see their own numbers.
            ->withCount(['customers' => fn ($query) => $query->visibleTo($actor)])
            ->get()
            ->map(fn (Package $package) => [
                'id' => $package->id,
                'name' => $package->name,
                'type' => $package->type->value,
                'status' => $package->status->value,
                'mbps' => $package->download_kbps / 1000,
                'price' => Money::short($package->price, $currency),
                'reseller_price' => $package->reseller_price === null ? null : Money::short($package->reseller_price, $currency),
                'customers' => (int) $package->getAttribute('customers_count'),
                'facts' => $this->facts($package, $newPrices->get($package->id)),
            ]);

        return Inertia::render('admin/packages/Index', [
            'packages' => $packages,
            'types' => PackageType::options(),
            'canManage' => Gate::allows('manage-packages'),
        ]);
    }

    /** The switch on the list: on sale, or hidden from customers. */
    public function sale(Request $request, Package $package, SwitchPackageSale $switch): RedirectResponse
    {
        $onSale = (bool) $request->validate(['on_sale' => ['required', 'boolean']])['on_sale'];
        $name = ['name' => $package->name];

        Inertia::flash('toast', match (true) {
            ! $switch->handle($package, $onSale) => ['type' => 'error', 'message' => __(':name is archived. Open it to bring it back.', $name)],
            $onSale => ['type' => 'success', 'message' => __(':name is on sale.', $name)],
            default => ['type' => 'success', 'message' => __(':name is hidden from customers.', $name)],
        });

        return to_route('admin.packages.index');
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

    /**
     * What is special about a package, for its line in the list. Plain ones have none.
     *
     * @return list<array{kind: string, text: string}>
     */
    private function facts(Package $package, ?Approval $newPrice): array
    {
        $time = fn (?string $time) => Carbon::parse((string) $time)->format('g:i A');
        $limit = $package->after_limit?->percent() ?? 100;
        $facts = [
            'price' => $newPrice ? __('New price :price waits for approval', ['price' => $this->prices($newPrice->after)]) : null,
            'staff' => match (true) {
                $package->status === PackageStatus::Hidden => __('Hidden, only staff can give it'),
                $package->status === PackageStatus::Active && ! $package->self_upgrade => __('Only staff can give it'),
                default => null,
            },
            'place' => $package->regions->isEmpty() ? null : __('Only in :regions', ['regions' => $package->regions->pluck('name')->sort()->implode(', ')]),
            'upload' => $package->upload_kbps === $package->download_kbps ? null : __('Upload :speed', ['speed' => Package::mbps($package->upload_kbps)]),
            'burst' => $package->burst_kbps ? __('Burst :speed for :seconds s', ['speed' => Package::mbps($package->burst_kbps), 'seconds' => $package->burst_seconds]) : null,
            'night' => $package->night_boost ? __('Night :speed×, :start to :end', ['speed' => $package->night_speed?->value, 'start' => $time($package->night_start), 'end' => $time($package->night_end)])
                .($package->night_days === BoostNights::Weekend ? ', '.$package->night_days->label() : '') : null,
            'limit' => $package->fair_use_gb ? __(':gb GB, then :rule', ['gb' => number_format($package->fair_use_gb), 'rule' => $limit < 100 ? __(':percent% speed', ['percent' => $limit]) : __('only a notice')]) : null,
        ];

        $lines = [];

        foreach ($facts as $kind => $text) {
            if (is_string($text)) {
                $lines[] = ['kind' => $kind, 'text' => $text];
            }
        }

        return $lines;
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

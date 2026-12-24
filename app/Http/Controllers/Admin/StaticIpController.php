<?php

namespace App\Http\Controllers\Admin;

use App\Actions\StaticIps\AssignStaticIp;
use App\Actions\StaticIps\ReleaseStaticIp;
use App\Actions\StaticIps\SaveIpBlock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignStaticIpRequest;
use App\Http\Requests\Admin\SaveIpBlockRequest;
use App\Models\Customer;
use App\Models\IpBlock;
use App\Models\Router;
use App\Models\StaticIp;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Static IPs page: public IP blocks per router and the addresses customers
 * rent from them. Assigning happens on the customer's page.
 */
class StaticIpController extends Controller
{
    /** The list's filter values: rented addresses, and released ones nobody can get yet. */
    private const USED = 'used';

    private const RESTING = 'resting';

    public function index(Request $request, Settings $settings): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $currency = $settings->currency();
        $timezone = $settings->now()->getTimezone();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([self::USED, self::RESTING])],
        ]);
        $status = $filters['status'] ?? self::USED;

        $blocks = IpBlock::visibleTo($actor)
            ->with(['router:id,name,pop_id', 'router.pop:id,name', 'staticIps' => fn ($query) => $query->taken()->select('id', 'ip_block_id', 'ip', 'customer_id')])
            ->orderBy('network')
            ->get();

        // Nobody finds a customer here they could not open.
        $customers = Customer::visibleTo($actor)->when(Gate::denies('viewAny', Customer::class), fn (Builder $query) => $query->whereRaw('1 = 0'));
        $ips = StaticIp::query()->whereIn('ip_block_id', $blocks->modelKeys());
        $used = (clone $ips)->whereNotNull('customer_id');
        $resting = (clone $ips)->taken()->whereNull('customer_id');
        $income = (int) (clone $used)->sum('price');

        return Inertia::render('admin/static-ips/Index', [
            'income' => $income > 0 ? Money::short($income, $currency) : null,
            // The fullest block first: it is the next one to run out.
            'blocks' => $blocks->map(function (IpBlock $block) use ($currency) {
                $used = $block->staticIps->whereNotNull('customer_id')->count();

                return [
                    'id' => $block->id,
                    'cidr' => $block->cidr(),
                    'router' => ['name' => $block->router->name, 'pop' => $block->router->pop->name],
                    'upstream' => $block->upstream,
                    'used' => $used,
                    'resting' => $block->staticIps->count() - $used,
                    'free' => $block->usable() - $block->staticIps->count(),
                    'usable' => $block->usable(),
                    'next_free' => $block->nextFree($block->staticIps->pluck('ip')->all()),
                    'price' => $block->price > 0 ? Money::short($block->price, $currency) : null,
                    'price_value' => Money::toDecimal($block->price),
                ];
            })->sortBy(fn (array $block) => $block['free'] / $block['usable'])->values(),
            'counts' => [self::USED => (clone $used)->count(), self::RESTING => (clone $resting)->count()],
            'ips' => ($status === self::RESTING ? $resting->oldest('released_at') : $used->latest('assigned_at'))
                ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->where(fn (Builder $query) => $query
                    ->where('ip', 'like', "%{$text}%")
                    ->orWhereIn('customer_id', (clone $customers)->search($text)->select('id'))))
                // Null for a customer this staff member may not see.
                ->with(['customer' => fn ($query) => $query->select('id', 'code', 'name')->whereIn('id', (clone $customers)->select('id'))])
                ->paginate(50)->withQueryString()->through(fn (StaticIp $staticIp) => [
                    'id' => $staticIp->id,
                    'ip' => $staticIp->ip,
                    'customer' => $staticIp->customer?->only(['id', 'code', 'name']),
                    'since' => ($staticIp->customer_id ? $staticIp->assigned_at : $staticIp->released_at)?->timezone($timezone)->format('j M Y'),
                    'free_on' => $staticIp->customer_id ? null : $staticIp->released_at?->addDays(IpBlock::REST_DAYS)->timezone($timezone)->format('j M Y'),
                    'price' => $staticIp->price > 0 ? Money::short($staticIp->price, $currency) : null,
                ]),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $status],
            'routers' => Router::visibleTo($actor)->with('pop:id,name')->orderBy('name')->get()
                ->map(fn (Router $router) => ['value' => (string) $router->id, 'label' => "{$router->name} · {$router->pop->name}"]),
            'currency' => $currency->symbol(),
            'restDays' => IpBlock::REST_DAYS,
            'canManage' => Gate::allows('manage-network'),
        ]);
    }

    public function storeBlock(SaveIpBlockRequest $request, SaveIpBlock $save): RedirectResponse
    {
        $block = $save->handle($request->values());

        return $this->done(__('Block :cidr added.', ['cidr' => $block->cidr()]));
    }

    public function updateBlock(SaveIpBlockRequest $request, IpBlock $ipBlock, SaveIpBlock $save): RedirectResponse
    {
        $this->authorizeBlock($request, $ipBlock);
        $save->handle($request->values(), $ipBlock);

        return $this->done(__('Block :cidr saved.', ['cidr' => $ipBlock->cidr()]));
    }

    public function assign(AssignStaticIpRequest $request, Customer $customer, AssignStaticIp $assign): RedirectResponse
    {
        $staticIp = $assign->handle($customer, $request->block(), $request->input('ip') ?: null, $request->price());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name now has :ip. If they are online, their router reconnects once to get it.', ['name' => $customer->name, 'ip' => $staticIp->ip])]);

        return to_route('admin.customers.show', $customer);
    }

    public function release(Request $request, StaticIp $staticIp, ReleaseStaticIp $release): RedirectResponse
    {
        $this->authorizeBlock($request, $staticIp->block);
        Gate::authorize('view', $staticIp->customer);
        $release->handle($staticIp);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':ip released. It rests for :days days before anyone else can get it.', ['ip' => $staticIp->ip, 'days' => IpBlock::REST_DAYS])]);

        return back();
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.static-ips');
    }

    private function authorizeBlock(Request $request, IpBlock $block): void
    {
        // Staff outside the router's region may not touch its blocks, even with the id.
        abort_unless(IpBlock::visibleTo($request->user('web'))->whereKey($block->id)->exists(), 403);
    }
}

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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Static IPs page: public IP blocks per router and the addresses customers
 * rent from them. Assigning happens on the customer's page.
 */
class StaticIpController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $currency = $this->settings->currency();

        $blocks = IpBlock::visibleTo($actor)
            ->with('router:id,name,pop_id', 'router.pop:id,name')
            ->withCount(['staticIps as assigned_count' => fn ($query) => $query->whereNotNull('customer_id')])
            ->withCount(['staticIps as taken_count' => fn ($query) => $query->taken()])
            ->orderBy('network')
            ->get();

        $assigned = StaticIp::query()
            ->whereNotNull('customer_id')
            ->whereIn('ip_block_id', $blocks->modelKeys())
            ->with('customer:id,code,name')
            ->latest('assigned_at');

        return Inertia::render('admin/static-ips/Index', [
            'stats' => [
                'in_use' => $blocks->sum('assigned_count'),
                'usable' => $blocks->sum(fn (IpBlock $block) => $block->usable()),
                'free' => $blocks->sum(fn (IpBlock $block) => $block->usable() - $block->getAttribute('taken_count')),
                'income' => Money::format((int) (clone $assigned)->sum('price'), $currency),
            ],
            'blocks' => $blocks->map(fn (IpBlock $block) => [
                'id' => $block->id,
                'cidr' => $block->cidr(),
                'gateway' => $block->gateway(),
                'router' => ['id' => $block->router_id, 'name' => $block->router->name, 'pop' => $block->router->pop->name],
                'upstream' => $block->upstream,
                'used' => $block->getAttribute('assigned_count'),
                'usable' => $block->usable(),
                'price' => Money::format($block->price, $currency),
                'price_value' => Money::toDecimal($block->price),
            ]),
            'assigned' => $assigned->paginate(50)->withQueryString()->through(fn (StaticIp $staticIp) => [
                'id' => $staticIp->id,
                'ip' => $staticIp->ip,
                'customer' => ['id' => $staticIp->customer_id, 'code' => $staticIp->customer?->code, 'name' => $staticIp->customer?->name],
                'since' => $staticIp->assigned_at?->toFormattedDateString(),
                'price' => Money::format($staticIp->price, $currency),
            ]),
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

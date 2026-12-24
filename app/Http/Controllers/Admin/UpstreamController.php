<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Network\CheckRouter;
use App\Actions\Network\CheckUpstreamLinks;
use App\Actions\Network\SaveUpstreamLink;
use App\Enums\Currency;
use App\Enums\UpstreamType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUpstreamLinkRequest;
use App\Models\Router;
use App\Models\UpstreamLink;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UpstreamController extends Controller
{
    public function index(Request $request, Settings $settings, BillingCalendar $calendar): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $currency = $settings->currency();
        $today = $calendar->today();
        $soon = $today->addDays(UpstreamLink::RENEW_DAYS)->toDateString();
        $renew = fn (UpstreamLink $link): bool => $link->in_use && $link->contract_ends_at !== null && $link->contract_ends_at->toDateString() <= $soon;
        // What needs someone comes first: down, then not known, then a contract to renew.
        $links = UpstreamLink::visibleTo($actor)->with('router.pop:id,name')->orderBy('name')->get()
            ->sortBy(fn (UpstreamLink $link) => match (true) {
                $link->isDown() => 0,
                $link->download_bps === null => 1,
                $renew($link) => 2,
                default => 3,
            })->values();
        $used = $links->where('in_use', true);
        $read = $used->min('checked_at');

        return Inertia::render('admin/Upstream', [
            'totals' => [
                'iig' => $this->capacity($used->where('type', UpstreamType::Iig), $currency),
                'local' => $this->capacity($used->where('type', '!=', UpstreamType::Iig), $currency),
                'cost' => $this->cost($used, $currency),
                // The oldest reading; checks run every 30 seconds, so an old one means they stopped.
                'checked' => $read?->diffForHumans(),
                'stale' => $read !== null && $read->lessThan(now()->subMinutes(5)),
            ],
            'links' => $links->map(fn (UpstreamLink $link) => [
                'id' => $link->id,
                'name' => $link->name,
                'type' => ['value' => $link->type->value, 'label' => $link->type->label()],
                'provider' => $link->provider,
                'router' => ['id' => $link->router_id, 'name' => $link->router->name, 'pop' => $link->router->pop->name],
                'interface' => $link->interface,
                'capacity_mbps' => $link->capacity_mbps,
                'price' => Money::toDecimal($link->price),
                'cost' => $link->price > 0 ? Money::short($link->monthlyCost(), $currency) : null,
                'price_each' => Money::short($link->price, $currency),
                'contract_ends_at' => $link->contract_ends_at?->toDateString(),
                'contract_ends' => $link->contract_ends_at?->format('j M Y'),
                // Below zero when it already ended; null when there is no hurry.
                'renew_days' => $renew($link) ? (int) CarbonImmutable::parse($today->toDateString())->diffInDays($link->contract_ends_at->toDateString()) : null,
                'in_use' => $link->in_use,
                'down' => $link->isDown(),
                'status' => $link->in_use
                    ? ['value' => $link->status->value, 'label' => $link->status->label(), 'tone' => $link->status->tone()]
                    : ['value' => 'off', 'label' => __('Not in use'), 'tone' => 'neutral'],
                'download_bps' => $link->download_bps,
                'upload_bps' => $link->upload_bps,
            ]),
            'routers' => Router::visibleTo($actor)->with('pop:id,name')->orderBy('name')->get()
                ->map(fn (Router $router) => ['value' => (string) $router->id, 'label' => "{$router->name} · {$router->pop->name}"]),
            'types' => UpstreamType::options(),
            'currency' => $currency->symbol(),
            'canManage' => Gate::allows('manage-upstream'),
        ]);
    }

    public function store(SaveUpstreamLinkRequest $request, SaveUpstreamLink $save, CheckRouter $check, CheckUpstreamLinks $links): RedirectResponse
    {
        return $this->checked($save->handle($request->values()), $check, $links);
    }

    public function update(SaveUpstreamLinkRequest $request, UpstreamLink $upstreamLink, SaveUpstreamLink $save, CheckRouter $check, CheckUpstreamLinks $links): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user('web');
        abort_unless(UpstreamLink::visibleTo($actor)->whereKey($upstreamLink->id)->exists(), 403);

        return $this->checked($save->handle($request->values(), $upstreamLink), $check, $links);
    }

    /** Reads the port straight away, so a mistyped name shows at once. */
    private function checked(UpstreamLink $link, CheckRouter $check, CheckUpstreamLinks $links): RedirectResponse
    {
        $error = null;

        if ($link->in_use) {
            /** @var Router $router */
            $router = $link->router()->first();
            $error = $check->handle($router);
            $links->handle($router);
            $link->refresh();
        }

        Inertia::flash('toast', $error || $link->status->tone() === 'danger'
            ? ['type' => 'warning', 'message' => __(':name saved. :problem', ['name' => $link->name, 'problem' => $error ?? $link->status->label().': '.$link->interface.'.'])]
            : ['type' => 'success', 'message' => __(':name saved.', ['name' => $link->name])]);

        return back();
    }

    /**
     * Only links that work count as capacity; one that is down is not free space.
     *
     * @param  Collection<int, UpstreamLink>  $links
     * @return array{working: int, mbps: int, download_bps: int, down_mbps: int, unknown_mbps: int, cost: string}
     */
    private function capacity(Collection $links, Currency $currency): array
    {
        $down = $links->filter(fn (UpstreamLink $link) => $link->isDown());
        // A port without a speed yet (a first reading, or a router that does not answer) says nothing about use.
        $working = $links->filter(fn (UpstreamLink $link) => ! $link->isDown() && $link->download_bps !== null);

        return [
            'working' => $working->count(),
            'mbps' => (int) $working->sum('capacity_mbps'),
            'download_bps' => (int) $working->sum('download_bps'),
            'down_mbps' => (int) $down->sum('capacity_mbps'),
            'unknown_mbps' => (int) $links->sum('capacity_mbps') - (int) $working->sum('capacity_mbps') - (int) $down->sum('capacity_mbps'),
            'cost' => $this->cost($links, $currency),
        ];
    }

    /** @param  Collection<int, UpstreamLink>  $links */
    private function cost(Collection $links, Currency $currency): string
    {
        return Money::short((int) $links->sum(fn (UpstreamLink $link) => $link->monthlyCost()), $currency);
    }
}

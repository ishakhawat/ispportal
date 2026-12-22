<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Network\CheckRouter;
use App\Actions\Network\CheckUpstreamLinks;
use App\Actions\Network\SaveUpstreamLink;
use App\Enums\UpstreamType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUpstreamLinkRequest;
use App\Models\Router;
use App\Models\UpstreamLink;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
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
        $links = UpstreamLink::visibleTo($actor)->with('router.pop:id,name')->orderByDesc('in_use')->orderBy('name')->get();
        $used = $links->where('in_use', true);
        $iig = $used->where('type', UpstreamType::Iig);
        $soon = $calendar->today()->addDays(UpstreamLink::RENEW_DAYS)->toDateString();

        return Inertia::render('admin/Upstream', [
            'totals' => [
                'iig' => $this->capacity($iig),
                'local' => $this->capacity($used->where('type', '!=', UpstreamType::Iig)),
                'cost' => Money::format((int) $used->sum(fn (UpstreamLink $link) => $link->monthlyCost()), $currency),
                'renewals' => $used->filter(fn (UpstreamLink $link) => $link->contract_ends_at && $link->contract_ends_at->toDateString() <= $soon)->count(),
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
                'cost' => Money::format($link->monthlyCost(), $currency),
                'contract_ends_at' => $link->contract_ends_at?->toDateString(),
                'contract_ends' => $link->contract_ends_at?->toFormattedDateString(),
                'renew' => $link->in_use && $link->contract_ends_at !== null && $link->contract_ends_at->toDateString() <= $soon,
                'in_use' => $link->in_use,
                'status' => $link->in_use
                    ? ['value' => $link->status->value, 'label' => $link->status->label(), 'tone' => $link->status->tone()]
                    : ['value' => 'off', 'label' => __('Not in use'), 'tone' => 'neutral'],
                'download_bps' => $link->download_bps,
                'upload_bps' => $link->upload_bps,
                'checked' => $link->checked_at?->diffForHumans(),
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
     * @param  Collection<int, UpstreamLink>  $links
     * @return array{count: int, mbps: int, download_bps: int}
     */
    private function capacity(Collection $links): array
    {
        return ['count' => $links->count(), 'mbps' => (int) $links->sum('capacity_mbps'), 'download_bps' => (int) $links->sum('download_bps')];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Enums\RouterStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePopRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\Pop;
use App\Models\Region;
use App\Models\Router;
use App\Support\PopSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * POPs: the places in each region where customers' lines meet the network.
 * They are never deleted: customers and routers point at them.
 */
class PopController extends Controller
{
    public function index(Request $request, PopSessions $sessions): Response
    {
        $actor = $this->actor($request);
        $online = $sessions->perPop();
        $offline = $sessions->offline()->groupBy('pop_id')->selectRaw('pop_id, count(*) as total')->pluck('total', 'pop_id');
        $boxes = FiberBox::visibleTo($actor)->toBase()->groupBy('pop_id')
            ->selectRaw('pop_id, count(*) as total, sum(ports) as ports')->get()->keyBy('pop_id');
        $onBoxes = Customer::query()->whereNotNull('fiber_box_id')->toBase()->groupBy('pop_id')
            ->selectRaw('pop_id, count(*) as total')->pluck('total', 'pop_id');

        return Inertia::render('admin/pops/Index', [
            // shortcut: no paging; the page searches them itself. Add paging past ~1,000 POPs.
            'pops' => Pop::visibleTo($actor)
                ->with(['region:id,name,code', 'routers:id,pop_id,status'])
                ->withCount('customers')
                ->orderBy(Region::query()->select('name')->whereColumn('regions.id', 'pops.region_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (Pop $pop) => [
                    ...$pop->only(['id', 'name', 'code', 'latitude', 'longitude']),
                    'region' => $pop->region->only(['id', 'name', 'code']),
                    'customers' => $pop->getAttribute('customers_count'),
                    // Without static IP and suspended customers: nobody can tell for them.
                    'online' => $online[$pop->id]['online'] ?? 0,
                    'offline' => (int) ($offline[$pop->id] ?? 0),
                    'routers' => $this->routers($pop),
                    'boxes' => (int) ($boxes[$pop->id]->total ?? 0),
                    'free_ports' => (int) ($boxes[$pop->id]->ports ?? 0) - (int) ($onBoxes[$pop->id] ?? 0),
                ]),
            'regions' => Region::visibleTo($actor)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Region $region) => ['value' => (string) $region->id, 'label' => $region->name]),
            'canManage' => Gate::allows('manage-network'),
            'canSeeCustomers' => Gate::allows('viewAny', Customer::class),
            // Null for regional staff: regions are the whole company's.
            'allRegions' => Gate::allows('manage-regions') ? Region::query()->orderBy('name')->get(['id', 'name', 'code']) : null,
        ]);
    }

    /**
     * The worst state of a POP's routers, in words.
     *
     * @return array{label: string, tone: string}
     */
    private function routers(Pop $pop): array
    {
        $states = $pop->routers->map(fn (Router $router) => $router->status);

        foreach ([RouterStatus::Unreachable, RouterStatus::HighLoad, RouterStatus::Unknown, RouterStatus::Online] as $status) {
            $count = $states->filter(fn (RouterStatus $state) => $state === $status)->count();

            if ($count > 0) {
                return [
                    'label' => match (true) {
                        $states->count() === 1 => $status->label(),
                        $count === $states->count() => "All {$count} ".lcfirst($status->label()),
                        default => "{$count} of {$states->count()} ".lcfirst($status->label()),
                    },
                    'tone' => $status->tone(),
                ];
            }
        }

        return ['label' => 'No router yet', 'tone' => 'neutral'];
    }

    public function store(SavePopRequest $request): RedirectResponse
    {
        $pop = Pop::create($request->validated());
        AuditLog::record(AuditAction::PopCreated, $pop, null, $this->snapshot($pop));

        return $this->saved(__('POP :name added.', ['name' => $pop->name]));
    }

    public function update(SavePopRequest $request, Pop $pop): RedirectResponse
    {
        // Staff outside the POP's region may not touch it, even with the id.
        abort_unless(Pop::visibleTo($request->user('web'))->whereKey($pop->id)->exists(), 403);

        $before = $this->snapshot($pop);

        DB::transaction(function () use ($request, $pop, $before) {
            $pop->update($request->validated());

            // Customers carry their POP's region: it decides which staff see them.
            if ($pop->wasChanged('region_id')) {
                $pop->customers()->update(['region_id' => $pop->region_id]);
            }

            AuditLog::record(AuditAction::PopUpdated, $pop, $before, $this->snapshot($pop));
        });

        return $this->saved(__('POP :name saved.', ['name' => $pop->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Pop $pop): array
    {
        return ['name' => $pop->name, 'code' => $pop->code, 'region_id' => $pop->region_id];
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.pops.index');
    }
}

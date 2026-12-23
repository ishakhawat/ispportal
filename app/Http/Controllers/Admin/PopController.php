<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePopRequest;
use App\Models\AuditLog;
use App\Models\Pop;
use App\Models\Region;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * POPs: the places in each region where customers' lines meet the network.
 * They are never deleted: customers and, later, routers point at them.
 */
class PopController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');

        return Inertia::render('admin/pops/Index', [
            'pops' => Pop::visibleTo($actor)
                ->with('region:id,name')
                ->withCount('customers')
                ->orderBy('name')
                ->get()
                ->map(fn (Pop $pop) => [
                    'id' => $pop->id,
                    'name' => $pop->name,
                    'code' => $pop->code,
                    'location' => $pop->latitude === null ? null : "{$pop->latitude}, {$pop->longitude}",
                    'region' => ['id' => $pop->region_id, 'name' => $pop->region->name],
                    'customers' => $pop->getAttribute('customers_count'),
                ]),
            'regions' => Region::visibleTo($actor)->orderBy('name')->get(['id', 'name'])
                ->map(fn (Region $region) => ['value' => (string) $region->id, 'label' => $region->name]),
            'canManage' => Gate::allows('manage-network'),
            // Null for regional staff: regions are the whole company's.
            'allRegions' => Gate::allows('manage-regions') ? Region::query()->orderBy('name')->get(['id', 'name', 'code']) : null,
        ]);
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

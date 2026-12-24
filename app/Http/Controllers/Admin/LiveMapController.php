<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CustomerStatus;
use App\Enums\FiberFault;
use App\Enums\RouterStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\Outage;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\FiberCheck;
use App\Support\PopSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Every POP with who is online, and the fiber boxes and customers of one POP. */
class LiveMapController extends Controller
{
    /** Dots on the map for one POP. */
    private const MAX_CUSTOMERS = 2000;

    public function __construct(private PopSessions $sessions, private BillingCalendar $calendar) {}

    public function __invoke(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $chosen = $request->validate(['pop' => ['nullable', 'integer']])['pop'] ?? null;
        $chosen = $chosen === null ? null : Pop::visibleTo($actor)->whereKey((int) $chosen)->firstOrFail();
        $live = $this->sessions->perPop();
        $outages = Outage::visibleTo($actor)->whereNull('ended_at')->with('pop.routers')->get()->keyBy('pop_id');
        $timezone = $this->calendar->today()->getTimezone();

        return Inertia::render('admin/LiveMap', [
            'pops' => Pop::visibleTo($actor)
                ->with(['region:id,name', 'routers:id,pop_id,status'])
                ->withCount(['customers' => fn ($query) => $query->where('status', CustomerStatus::Active)])
                ->orderBy('name')->get()
                ->map(function (Pop $pop) use ($live, $outages, $timezone) {
                    $outage = $outages->get($pop->id);

                    return [
                        ...$pop->only(['id', 'name', 'latitude', 'longitude']),
                        'region' => $pop->region->name,
                        'customers' => $pop->getAttribute('customers_count'),
                        'online' => $live[$pop->id]['online'] ?? 0,
                        'router_down' => $pop->routers->contains(fn (Router $router) => $router->status === RouterStatus::Unreachable),
                        'outage' => $outage ? [
                            'dropped' => $outage->dropped,
                            'since' => $outage->started_at->timezone($timezone)->format('j M, g:i A'),
                            'hint' => $outage->hint(),
                        ] : null,
                    ];
                }),
            'chosen' => $chosen?->id,
            ...$this->zone($actor, $chosen),
            'guide' => FiberFault::guide(),
            'canPlan' => Gate::allows('create', Customer::class),
            'recent' => Outage::visibleTo($actor)->whereNotNull('ended_at')->with('pop:id,name')->latest('started_at')->limit(5)->get()
                ->map(fn (Outage $outage) => [
                    'id' => $outage->id,
                    'pop' => $outage->pop->name,
                    'dropped' => $outage->dropped,
                    'started' => $outage->started_at->timezone($timezone)->format('j M, g:i A'),
                    'lasted' => $outage->started_at->diffForHumans($outage->ended_at, ['syntax' => true, 'parts' => 2]),
                ]),
            'tiles' => config('services.map'),
        ]);
    }

    /**
     * The chosen POP's fiber boxes and customers, each with what to check.
     *
     * @return array{boxes: list<array<string, mixed>>, customers: list<array<string, mixed>>}
     */
    private function zone(User $actor, ?Pop $pop): array
    {
        if (! $pop) {
            return ['boxes' => [], 'customers' => []];
        }

        $check = new FiberCheck($this->sessions, [$pop->id]);
        $customers = Gate::allows('viewAny', Customer::class)
            ? Customer::visibleTo($actor)
                ->where('pop_id', $pop->id)
                ->where('status', CustomerStatus::Active)
                ->whereNotNull('latitude')->whereNotNull('longitude')
                ->orderBy('id')
                ->limit(self::MAX_CUSTOMERS)
                ->get(['id', 'name', 'code', 'phone', 'latitude', 'longitude', 'pop_id', 'fiber_box_id', 'fiber_port', 'status', 'connection_type'])
            : collect();

        return [
            'boxes' => array_values(FiberBox::query()->where('pop_id', $pop->id)
                ->withCount(['customers' => fn ($query) => $query->where('status', CustomerStatus::Active)])
                ->get()->sortBy('code', SORT_NATURAL)
                ->map(fn (FiberBox $box) => [
                    ...$box->only(['id', 'code', 'place', 'latitude', 'longitude']),
                    'customers' => $box->getAttribute('customers_count'),
                    ...$check->counts($box->id),
                    'fault' => $check->box($box->id, $pop->id)->value,
                ])->all()),
            'customers' => array_values($customers->map(fn (Customer $customer) => [
                ...$customer->only(['id', 'name', 'code', 'phone', 'latitude', 'longitude', 'fiber_box_id', 'fiber_port']),
                // Null: static IP customers do not report.
                'online' => $check->online($customer),
                'fault' => $check->customer($customer)->value,
            ])->all()),
        ];
    }
}

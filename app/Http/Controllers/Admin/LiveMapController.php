<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\RouterStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Outage;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\PopSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Every POP with who is online, and the places of one POP's customers. */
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
                            'since' => $outage->started_at->timezone($timezone)->format('j M, g:i a'),
                            'hint' => $outage->hint(),
                        ] : null,
                    ];
                }),
            'chosen' => $chosen?->id,
            'customers' => $chosen && Gate::allows('viewAny', Customer::class) ? $this->customers($actor, $chosen) : [],
            'recent' => Outage::visibleTo($actor)->whereNotNull('ended_at')->with('pop:id,name')->latest('started_at')->limit(5)->get()
                ->map(fn (Outage $outage) => [
                    'id' => $outage->id,
                    'pop' => $outage->pop->name,
                    'dropped' => $outage->dropped,
                    'started' => $outage->started_at->timezone($timezone)->format('j M, g:i a'),
                    'lasted' => $outage->started_at->diffForHumans($outage->ended_at, ['syntax' => true, 'parts' => 2]),
                ]),
            'tiles' => config('services.map'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function customers(User $actor, Pop $pop): array
    {
        $online = $this->sessions->onlineAt($pop->id);

        return array_values(Customer::visibleTo($actor)
            ->where('pop_id', $pop->id)
            ->where('status', CustomerStatus::Active)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->orderBy('id')
            ->limit(self::MAX_CUSTOMERS)
            ->get(['id', 'name', 'code', 'latitude', 'longitude', 'connection_type'])
            ->map(fn (Customer $customer) => [
                ...$customer->only(['id', 'name', 'code', 'latitude', 'longitude']),
                // Null: static IP customers do not report.
                'online' => $customer->connection_type !== ConnectionType::Static ? isset($online[$customer->id]) : null,
            ])->all());
    }
}

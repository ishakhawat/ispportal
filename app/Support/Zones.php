<?php

namespace App\Support;

use App\Enums\RouterStatus;
use App\Models\Outage;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
use Illuminate\Support\Collection;

/** Every POP a staff member may see, with who of those who report is online and what is wrong: for the live map and the dashboard. */
class Zones
{
    public function __construct(private PopSessions $sessions, private BillingCalendar $calendar) {}

    /** @return Collection<int, array{id: int, name: string, code: string, latitude: float|null, longitude: float|null, region: string, customers: int, online: int, router_down: bool, outage: array{dropped: int, since: string, hint: string}|null}> */
    public function for(User $actor): Collection
    {
        $live = $this->sessions->perPop();
        $outages = Outage::visibleTo($actor)->whereNull('ended_at')->with('pop.routers')->get()->keyBy('pop_id');
        $timezone = $this->calendar->today()->getTimezone();

        return Pop::visibleTo($actor)
            ->with(['region:id,name', 'routers:id,pop_id,status'])
            ->withCount(['customers' => fn ($query) => $query->reportsOnline()])
            ->orderBy('name')->get()->toBase()
            ->map(function (Pop $pop) use ($live, $outages, $timezone) {
                $outage = $outages->get($pop->id);

                return [
                    'id' => $pop->id,
                    'name' => $pop->name,
                    'code' => $pop->code,
                    'latitude' => $pop->latitude,
                    'longitude' => $pop->longitude,
                    'region' => $pop->region->name,
                    'customers' => (int) $pop->getAttribute('customers_count'),
                    'online' => $live[$pop->id]['online'] ?? 0,
                    'router_down' => $pop->routers->contains(fn (Router $router) => $router->status === RouterStatus::Unreachable),
                    'outage' => $outage ? [
                        'dropped' => $outage->dropped,
                        'since' => $outage->started_at->timezone($timezone)->format('j M, g:i A'),
                        'hint' => $outage->hint(),
                    ] : null,
                ];
            });
    }
}

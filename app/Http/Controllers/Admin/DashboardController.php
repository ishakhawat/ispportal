<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\Attention;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\MonthlyReport;
use App\Support\PopSessions;
use App\Support\Settings;
use App\Support\UsageHistory;
use App\Support\Zones;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first screen after signing in. Everyone may open it; each part is sent only
 * to staff with that permission, and counts only the customers they may see.
 */
class DashboardController extends Controller
{
    /** Zones on the dashboard, the ones with trouble first; the live map shows all. */
    private const ZONES = 5;

    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    public function __invoke(Request $request, UsageHistory $usage, Attention $attention, PopSessions $sessions, Zones $zones): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $customers = $actor->can('viewAny', Customer::class);
        $billing = $actor->can('view-billing');

        // Closures: a refresh works out only the parts it asks for.
        return Inertia::render('admin/Dashboard', [
            'today' => $this->calendar->today()->format('l, j F Y'),
            'customers' => fn () => $customers ? $this->customers($actor, $sessions) : null,
            'money' => fn () => $billing ? $this->money($actor) : null,
            'payments' => fn () => $billing ? $this->payments($actor) : null,
            'zones' => fn () => $actor->can('view-network') ? $this->zones($actor, $zones) : null,
            'attention' => fn () => $attention->for($actor),
            'canReport' => $actor->can('view-reports'),
            // Loaded after the page itself: it adds up every customer's days.
            'traffic' => Inertia::defer(fn () => $customers ? $usage->network($actor) : null),
        ]);
    }

    /** @return array{active: int, new: int, online: int} active and online leave out static IPs, which never report */
    private function customers(User $actor, PopSessions $sessions): array
    {
        return [
            'active' => Customer::visibleTo($actor)->reportsOnline()->count(),
            'new' => Customer::visibleTo($actor)->where('created_at', '>=', $this->calendar->today()->startOfMonth()->utc())->count(),
            'online' => $sessions->countOnline(Customer::visibleTo($actor)),
        ];
    }

    /**
     * What came in, beside the day and the month before, and what is still to collect.
     *
     * @return array<string, mixed>
     */
    private function money(User $actor): array
    {
        $today = $this->calendar->today();
        $month = $today->startOfMonth();
        $last = $month->subMonth();
        $now = (new MonthlyReport($actor, $month, $today))->collectedPerDay();
        $before = (new MonthlyReport($actor, $last, $today))->collectedPerDay();
        // Day 31 is compared with all of a shorter month.
        $sameDay = min($today->day, $last->daysInMonth);
        $running = fn (array $days, int $day): int => array_sum(array_filter($days, fn (int $key) => $key <= $day, ARRAY_FILTER_USE_KEY));
        $difference = $running($now, $today->day) - $running($before, $sameDay);
        $overdue = Invoice::visibleTo($actor)->overdue($today);

        return [
            'today' => $this->format($now[$today->day] ?? 0),
            'yesterday' => $this->format($today->day > 1 ? ($now[$today->day - 1] ?? 0) : ($before[$last->daysInMonth] ?? 0)),
            'month' => $month->format('F'),
            'collected' => $this->format($running($now, $today->day)),
            // Null when nothing came in last month: there is nothing to compare with.
            'difference' => $before === [] ? null : ['amount' => $this->format(abs($difference)), 'sign' => $difference <=> 0, 'day' => $last->setDay($sameDay)->format('j F')],
            'overdue' => $this->format((int) (clone $overdue)->sum('total')),
            'overdue_count' => $overdue->count(),
            'last_month' => $last->format('F'),
            'last_so_far' => $this->format($running($before, $sameDay)),
            // Both months day by day, added up; null for days that have not come or do not exist.
            'days' => array_map(function (int $day) use ($running, $now, $before, $today, $last) {
                $totals = [$day <= $today->day ? $running($now, $day) : null, $day <= $last->daysInMonth ? $running($before, $day) : null];

                // Paisa to whole money, so the scale of the graph has round steps.
                return [
                    'values' => array_map(fn (?int $total) => $total === null ? null : $total / 100, $totals),
                    'texts' => array_map(fn (?int $total) => $total === null ? '–' : $this->format($total), $totals),
                ];
            }, range(1, max($month->daysInMonth, $last->daysInMonth))),
            'currency' => $this->settings->currency()->symbol(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function payments(User $actor): array
    {
        return array_values(Payment::visibleTo($actor)
            ->with(['customer:id,name', 'invoice:id,currency'])
            ->latest('paid_at')->latest('id')
            ->limit(5)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'invoice_id' => $payment->invoice_id,
                'customer' => $payment->customer->name,
                'method' => $payment->method->label(),
                'amount' => Money::short($payment->amount, $payment->invoice->currency),
                'at' => $payment->paid_at->diffForHumans(),
            ])->all());
    }

    /** @return array{total: int, worst: list<array{id: int, name: string, customers: int, online: int, trouble: string|null}>} */
    private function zones(User $actor, Zones $list): array
    {
        $zones = $list->for($actor);

        return [
            'total' => $zones->count(),
            'worst' => array_values($zones
                ->map(fn (array $zone) => [
                    'id' => $zone['id'],
                    'name' => $zone['name'],
                    'customers' => $zone['customers'],
                    'online' => $zone['online'],
                    'trouble' => $zone['outage'] ? 'Outage' : ($zone['router_down'] ? 'Router down' : null),
                ])
                ->sortBy(fn (array $zone) => [$zone['trouble'] === null, $zone['customers'] === 0 ? 1 : $zone['online'] / $zone['customers']])
                ->take(self::ZONES)->all()),
        ];
    }

    private function format(int $amount): string
    {
        return Money::short($amount, $this->settings->currency());
    }
}

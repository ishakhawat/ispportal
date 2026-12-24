<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApprovalStatus;
use App\Enums\CheckoutStatus;
use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
use App\Enums\InvoiceStatus;
use App\Enums\RouterStatus;
use App\Enums\TicketStatus;
use App\Enums\UpstreamStatus;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\FieldJob;
use App\Models\Invoice;
use App\Models\Outage;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Ticket;
use App\Models\UpstreamLink;
use App\Models\User;
use App\Support\Backups;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use App\Support\UsageHistory;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The first screen after signing in. Everyone may open it; each part is sent only
 * to staff with that permission, and counts only the customers they may see.
 */
class DashboardController extends Controller
{
    private const EXPIRING_DAYS = 3;

    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    public function __invoke(Request $request, UsageHistory $usage): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $customers = $actor->can('viewAny', Customer::class);
        $billing = $actor->can('view-billing');

        return Inertia::render('admin/Dashboard', [
            'today' => $this->calendar->today()->format('l, j F Y'),
            'customers' => $customers ? $this->customers($actor) : null,
            'money' => $billing ? $this->money($actor) : null,
            'payments' => $billing ? $this->payments($actor) : null,
            'routers' => $actor->can('view-network') ? $this->routers($actor) : null,
            'attention' => $this->attention($actor),
            'canCreate' => $actor->can('create', Customer::class),
            // Loaded after the page itself: it adds up every customer's days.
            'traffic' => Inertia::defer(fn () => $customers ? $usage->network($actor) : null),
        ]);
    }

    /** @return array{active: int, new: int, online: int, expiring: int} */
    private function customers(User $actor): array
    {
        $active = Customer::visibleTo($actor)->where('status', CustomerStatus::Active);
        $today = $this->calendar->today();

        return [
            'active' => (clone $active)->count(),
            'new' => Customer::visibleTo($actor)->where('created_at', '>=', $today->startOfMonth()->utc())->count(),
            // shortcut: a session whose stop record never arrived still counts, as in UpdateLiveSessions.
            'online' => DB::table('radacct')
                ->whereNull('acctstoptime')
                ->where(fn ($query) => $query
                    ->whereIn('username', Customer::visibleTo($actor)->whereNotNull('pppoe_username')->select('pppoe_username'))
                    ->orWhereIn('username', Customer::visibleTo($actor)->whereNotNull('mac_address')->select('mac_address')))
                ->distinct()
                ->count('username'),
            'expiring' => (clone $active)
                ->whereDate('expires_at', '>=', $today->toDateString())
                ->whereDate('expires_at', '<=', $today->addDays(self::EXPIRING_DAYS)->toDateString())
                ->count(),
        ];
    }

    /** @return array{collected: string, billed: string} */
    private function money(User $actor): array
    {
        $month = $this->calendar->today()->startOfMonth()->utc();

        return [
            'collected' => $this->format((int) Payment::visibleTo($actor)->where('paid_at', '>=', $month)->sum('amount')),
            'billed' => $this->format((int) Invoice::visibleTo($actor)->where('created_at', '>=', $month)->sum('total')),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function payments(User $actor): array
    {
        return array_values(Payment::visibleTo($actor)
            ->with(['customer:id,name,code', 'invoice:id,currency'])
            ->latest('paid_at')->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'invoice_id' => $payment->invoice_id,
                'customer' => ['name' => $payment->customer->name, 'code' => $payment->customer->code],
                'method' => $payment->method->label(),
                'amount' => Money::format($payment->amount, $payment->invoice->currency),
                'at' => $payment->paid_at->diffForHumans(),
            ])->all());
    }

    /** @return list<array<string, mixed>> */
    private function routers(User $actor): array
    {
        return array_values(Router::visibleTo($actor)->with('pop:id,name')->orderBy('name')->get()
            ->map(fn (Router $router) => [
                'id' => $router->id,
                'name' => $router->name,
                'pop' => $router->pop->name,
                'status' => ['value' => $router->status->value, 'label' => $router->status->label(), 'tone' => $router->status->tone()],
                'cpu_load' => $router->cpu_load,
                'sessions' => $router->sessions,
            ])->all());
    }

    /**
     * What someone should act on now, most urgent first.
     *
     * @return list<array{title: string, text: string, tone: string, url: string|null}>
     */
    private function attention(User $actor): array
    {
        // A development machine has neither the scheduler nor backups.
        $items = $actor->can('manage-settings') && app()->isProduction() ? $this->serverWarnings() : [];

        if ($actor->can('view-network')) {
            foreach (Outage::visibleTo($actor)->whereNull('ended_at')->with('pop.routers')->oldest('started_at')->get() as $outage) {
                $items[] = [
                    'title' => $this->count($outage->dropped, 'customer')." at {$outage->pop->name} went offline together",
                    'text' => "Since {$outage->started_at->diffForHumans()}. {$outage->hint()}",
                    'tone' => 'danger',
                    'url' => route('admin.live-map', ['pop' => $outage->pop_id]),
                ];
            }

            foreach (Router::visibleTo($actor)->with('pop:id,name')->where('status', RouterStatus::Unreachable)->orderBy('name')->get() as $router) {
                $items[] = [
                    'title' => "{$router->name} is unreachable",
                    'text' => "At {$router->pop->name}. Last checked {$router->checked_at?->diffForHumans()}.",
                    'tone' => 'danger',
                    'url' => route('admin.network'),
                ];
            }
        }

        if ($actor->can('view-upstream')) {
            $links = UpstreamLink::visibleTo($actor)->where('in_use', true)->orderBy('name')->get();
            $soon = $this->calendar->today()->addDays(UpstreamLink::RENEW_DAYS)->toDateString();

            foreach ($links->whereIn('status', [UpstreamStatus::Down, UpstreamStatus::Missing]) as $link) {
                $items[] = [
                    'title' => "Upstream {$link->name}: ".strtolower($link->status->label()),
                    'text' => "{$link->interface}, checked {$link->checked_at?->diffForHumans()}.",
                    'tone' => 'danger',
                    'url' => route('admin.upstream'),
                ];
            }

            foreach ($links->filter(fn (UpstreamLink $link) => $link->contract_ends_at && $link->contract_ends_at->toDateString() <= $soon) as $link) {
                $items[] = [
                    'title' => "Renew upstream {$link->name}",
                    'text' => "The contract ends on {$link->contract_ends_at?->format('j M Y')}.",
                    'tone' => 'warning',
                    'url' => route('admin.upstream'),
                ];
            }
        }

        $approvals = Approval::visibleTo($actor)->where('status', ApprovalStatus::Waiting)->where('requested_by', '!=', $actor->id)->count();

        if ($approvals > 0) {
            $items[] = [
                'title' => $this->count($approvals, 'request').' waiting for approval',
                'text' => 'A colleague needs a second person to say yes.',
                'tone' => 'warning',
                'url' => route('admin.approvals'),
            ];
        }

        if ($actor->can('view-billing')) {
            $refunds = Checkout::visibleTo($actor)->where('status', CheckoutStatus::RefundDue)->count();

            if ($refunds > 0) {
                $items[] = [
                    'title' => $this->count($refunds, 'online payment').' to refund',
                    'text' => 'They arrived after the bill was paid another way.',
                    'tone' => 'danger',
                    'url' => route('admin.billing'),
                ];
            }
        }

        if ($actor->can('viewAny', Customer::class)) {
            $tickets = Ticket::visibleTo($actor)->where('status', TicketStatus::Open);
            $oldest = (clone $tickets)->oldest('last_message_at')->first();

            if ($oldest) {
                $items[] = [
                    'title' => $this->count($tickets->count(), 'ticket').' waiting for a reply',
                    'text' => "The oldest is from {$oldest->last_message_at->diffForHumans()}.",
                    'tone' => 'warning',
                    'url' => route('admin.tickets', ['status' => TicketStatus::Open->value]),
                ];
            }
        }

        if ($actor->can('create', Customer::class)) {
            $unchecked = Customer::visibleTo($actor)->whereNull('kyc_verified_at')->whereNotNull('nid')->whereNotNull('nid_front')->whereNotNull('nid_back')->whereNot('status', CustomerStatus::Closed);
            $first = (clone $unchecked)->oldest('id')->first();

            if ($first) {
                $items[] = [
                    'title' => $this->count($unchecked->count(), 'NID').' to check',
                    'text' => "Start with {$first->name}. The next one shows here when it is done.",
                    'tone' => 'neutral',
                    'url' => route('admin.customers.show', $first),
                ];
            }
        }

        $jobs = FieldJob::query()->where('status', FieldJobStatus::Open)->where('assigned_to', $actor->id)->count();

        if ($jobs > 0) {
            $items[] = [
                'title' => $this->count($jobs, 'technician job').' for you',
                'text' => 'Visits given to you that are not finished.',
                'tone' => 'warning',
                'url' => route('admin.jobs', ['status' => FieldJobStatus::Open->value]),
            ];
        }

        if ($actor->can('view-billing')) {
            $overdue = Invoice::visibleTo($actor)->where('status', InvoiceStatus::Unpaid)->whereDate('due_at', '<', $this->calendar->today()->toDateString());
            $count = (clone $overdue)->count();

            if ($count > 0) {
                $items[] = [
                    'title' => $this->count($count, 'overdue bill'),
                    'text' => $this->format((int) $overdue->sum('total')).' to collect.',
                    'tone' => 'warning',
                    'url' => route('admin.billing', ['status' => 'overdue']),
                ];
            }
        }

        if ($actor->can('viewAny', Customer::class)) {
            $suspended = Customer::visibleTo($actor)
                ->where('suspended_unpaid', true)
                ->where('suspended_at', '>=', $this->calendar->today()->utc())
                ->count();

            if ($suspended > 0) {
                $items[] = [
                    'title' => $this->count($suspended, 'customer').' suspended today',
                    'text' => 'Their bills were not paid in time.',
                    'tone' => 'neutral',
                    'url' => route('admin.customers.index', ['status' => CustomerStatus::Suspended->value]),
                ];
            }
        }

        // Each check adds its own; sorting is stable, so they keep their order within a tone.
        return array_values(collect($items)->sortBy(fn (array $item) => array_search($item['tone'], ['danger', 'warning', 'neutral'], true))->all());
    }

    /**
     * What stopped on the server itself.
     *
     * @return list<array{title: string, text: string, tone: string, url: string|null}>
     */
    private function serverWarnings(): array
    {
        $items = [];

        if (Cache::get('schedule:last', 0) < now()->subMinutes(5)->timestamp) {
            $items[] = [
                'title' => 'Automatic work has stopped',
                'text' => 'No bills, suspensions or router checks run until the scheduler is started on the server.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        if (Cache::get(Backups::LAST, 0) < now()->subHours(26)->timestamp) {
            $items[] = [
                'title' => 'No backup in the last day',
                'text' => 'Run backup:run on the server to see why.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        if ($this->queueIsStuck()) {
            $items[] = [
                'title' => 'SMS and reconnections are waiting',
                'text' => 'Check that the queue worker runs on the server and works both queues, default and low.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        if ($failed > 0) {
            $items[] = [
                'title' => $this->count($failed, 'background job').' failed in the last day',
                'text' => 'Such as an SMS that was not sent. Run queue:failed on the server to see why.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        return $items;
    }

    /** Codes and reconnections go out in seconds; a large SMS run on "low" may take hours, but not a day. */
    private function queueIsStuck(): bool
    {
        return collect(['default' => now()->subMinutes(10), 'low' => now()->subDay()])
            ->contains(fn (CarbonInterface $limit, string $queue) => (Queue::creationTimeOfOldestPendingJob($queue) ?? PHP_INT_MAX) < $limit->timestamp);
    }

    private function count(int $count, string $noun): string
    {
        return number_format($count).' '.str($noun)->plural($count);
    }

    private function format(int $amount): string
    {
        return Money::format($amount, $this->settings->currency());
    }
}

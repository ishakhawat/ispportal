<?php

namespace App\Support;

use App\Enums\ApprovalStatus;
use App\Enums\CheckoutStatus;
use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
use App\Enums\RouterStatus;
use App\Enums\TicketStatus;
use App\Enums\UpstreamStatus;
use App\Models\Approval;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\FieldJob;
use App\Models\Invoice;
use App\Models\Outage;
use App\Models\Router;
use App\Models\Ticket;
use App\Models\UpstreamLink;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/** The list behind the dashboard's "Do now" and the bell in the header. */
class Attention
{
    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    /**
     * What someone should act on now, most urgent first. The bell calls a line new when it has not
     * shown its key before, or when the mark (the date of the newest one behind the line) is later.
     *
     * @return list<array{key: string, mark: string, kind: string, title: string, text: string, tone: string, url: string|null}>
     */
    public function for(User $actor): array
    {
        // A development machine has neither the scheduler nor backups.
        $items = $actor->can('manage-settings') && app()->isProduction() ? $this->serverWarnings() : [];

        if ($actor->can('view-network')) {
            foreach (Outage::visibleTo($actor)->whereNull('ended_at')->with('pop.routers')->oldest('started_at')->get() as $outage) {
                $items[] = [
                    'key' => "outage-{$outage->id}",
                    'mark' => '',
                    'kind' => 'outage',
                    'title' => $this->count($outage->dropped, 'customer')." at {$outage->pop->name} went offline together",
                    'text' => "Since {$outage->started_at->diffForHumans()}. {$outage->hint()}",
                    'tone' => 'danger',
                    'url' => route('admin.live-map', ['pop' => $outage->pop_id]),
                ];
            }

            foreach (Router::visibleTo($actor)->with('pop:id,name')->where('status', RouterStatus::Unreachable)->orderBy('name')->get() as $router) {
                $items[] = [
                    'key' => "router-{$router->id}",
                    'mark' => '',
                    'kind' => 'router',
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
                    'key' => "upstream-{$link->id}",
                    'mark' => '',
                    'kind' => 'upstream',
                    'title' => "Upstream {$link->name}: ".strtolower($link->status->label()),
                    'text' => "{$link->interface}, checked {$link->checked_at?->diffForHumans()}.",
                    'tone' => 'danger',
                    'url' => route('admin.upstream'),
                ];
            }

            foreach ($links->filter(fn (UpstreamLink $link) => $link->contract_ends_at && $link->contract_ends_at->toDateString() <= $soon) as $link) {
                $items[] = [
                    'key' => "renew-{$link->id}",
                    'mark' => '',
                    'kind' => 'upstream',
                    'title' => "Renew upstream {$link->name}",
                    'text' => "The contract ends on {$link->contract_ends_at?->format('j M Y')}.",
                    'tone' => 'warning',
                    'url' => route('admin.upstream'),
                ];
            }
        }

        $approvals = Approval::visibleTo($actor)->where('status', ApprovalStatus::Waiting)->where('requested_by', '!=', $actor->id);

        if ($approvals->exists()) {
            $items[] = [
                'key' => 'approvals',
                'mark' => (string) $approvals->max('created_at'),
                'kind' => 'approval',
                'title' => $this->count($approvals->count(), 'request').' waiting for approval',
                'text' => 'A colleague needs a second person to say yes.',
                'tone' => 'warning',
                'url' => route('admin.approvals'),
            ];
        }

        if ($actor->can('view-billing')) {
            $refunds = Checkout::visibleTo($actor)->where('status', CheckoutStatus::RefundDue);

            if ($refunds->exists()) {
                $items[] = [
                    'key' => 'refunds',
                    'mark' => (string) $refunds->max('updated_at'),
                    'kind' => 'refund',
                    'title' => $this->count($refunds->count(), 'online payment').' to refund',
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
                    'key' => 'tickets',
                    'mark' => (string) $tickets->max('last_message_at'),
                    'kind' => 'ticket',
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
                    'key' => 'nids',
                    'mark' => '',
                    'kind' => 'nid',
                    'title' => $this->count($unchecked->count(), 'NID').' to check',
                    'text' => "Start with {$first->name}. The next one shows here when it is done.",
                    'tone' => 'neutral',
                    'url' => route('admin.customers.show', $first),
                ];
            }
        }

        $jobs = FieldJob::query()->where('status', FieldJobStatus::Open)->where('assigned_to', $actor->id);

        if ($jobs->exists()) {
            $items[] = [
                'key' => 'jobs',
                'mark' => (string) $jobs->max('updated_at'),
                'kind' => 'job',
                'title' => $this->count($jobs->count(), 'technician job').' for you',
                'text' => 'Visits given to you that are not finished.',
                'tone' => 'warning',
                'url' => route('admin.jobs', ['status' => FieldJobStatus::Open->value]),
            ];
        }

        if ($actor->can('view-billing')) {
            $overdue = Invoice::visibleTo($actor)->overdue($this->calendar->today());
            $count = (clone $overdue)->count();

            if ($count > 0) {
                $items[] = [
                    'key' => 'bills',
                    'mark' => (string) $overdue->max('due_at'),
                    'kind' => 'bill',
                    'title' => $this->count($count, 'overdue bill'),
                    'text' => Money::short((int) $overdue->sum('total'), $this->settings->currency()).' to collect.',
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
                    'key' => 'suspended',
                    'mark' => '',
                    'kind' => 'suspended',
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
     * @return list<array{key: string, mark: string, kind: string, title: string, text: string, tone: string, url: string|null}>
     */
    private function serverWarnings(): array
    {
        $items = [];

        if (Cache::get('schedule:last', 0) < now()->subMinutes(5)->timestamp) {
            $items[] = [
                'key' => 'server-schedule',
                'mark' => '',
                'kind' => 'server',
                'title' => 'Automatic work has stopped',
                'text' => 'No bills, suspensions or router checks run until the scheduler is started on the server.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        if (Cache::get(Backups::LAST, 0) < now()->subHours(26)->timestamp) {
            $items[] = [
                'key' => 'server-backup',
                'mark' => '',
                'kind' => 'server',
                'title' => 'No backup in the last day',
                'text' => 'Run backup:run on the server to see why.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        if ($this->queueIsStuck()) {
            $items[] = [
                'key' => 'server-queue',
                'mark' => '',
                'kind' => 'server',
                'title' => 'SMS and reconnections are waiting',
                'text' => 'Check that the queue worker runs on the server and works both queues, default and low.',
                'tone' => 'danger',
                'url' => null,
            ];
        }

        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay());

        if ($failed->exists()) {
            $items[] = [
                'key' => 'server-failed',
                'mark' => (string) $failed->max('failed_at'),
                'kind' => 'server',
                'title' => $this->count($failed->count(), 'background job').' failed in the last day',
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
}

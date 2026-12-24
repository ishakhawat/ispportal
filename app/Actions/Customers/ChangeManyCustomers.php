<?php

namespace App\Actions\Customers;

use App\Actions\Approvals\RequestApproval;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Jobs\ChangeCustomers;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Support\BillingCalendar;
use Illuminate\Support\Arr;

/**
 * Suspends, restores, moves or texts the chosen customers now, or asks a second person first when
 * there are more than WITHOUT_APPROVAL. The request holds the exact customers, so
 * who approves it gets what was asked and not whoever matches the filter by then.
 */
class ChangeManyCustomers
{
    public const WITHOUT_APPROVAL = 50;

    /** Customers in one queued job, well inside a worker's 60 seconds. */
    private const PER_JOB = 100;

    public function __construct(private RequestApproval $approval, private BillingCalendar $calendar) {}

    /**
     * @param  Package|User  $subject  what the request is about: the package they leave, or who asks
     * @param  list<int>  $ids  customers the staff member may change
     * @param  array<string, mixed>  $before  shown to who approves
     * @param  array<string, mixed>  $change  what ChangeCustomers needs, and what is shown to who approves
     * @return bool false when it waits for a second person
     */
    public function handle(ApprovalAction $action, Package|User $subject, array $ids, array $before, array $change, User $by): bool
    {
        if (count($ids) <= self::WITHOUT_APPROVAL) {
            // An SMS may have to wait for the morning; the rest is done when the page comes back.
            $action === ApprovalAction::BulkSms
                ? $this->queue($action, [...$change, 'ids' => $ids], $by)
                : ChangeCustomers::dispatchSync($action, $ids, $change, $by);

            return true;
        }

        $pops = Customer::query()->whereIntegerInRaw('customers.id', $ids)
            ->join('pops', 'pops.id', '=', 'customers.pop_id')
            ->groupBy('pops.name')->orderBy('pops.name')
            ->selectRaw('pops.name as pop, count(*) as total')->toBase()->pluck('total', 'pop');

        $change = [
            'customers' => count($ids),
            'pops' => $pops->map(fn ($total, $pop) => "{$pop} ({$total})")->implode(', '),
            ...$change,
            'ids' => $ids,
        ];

        if ($this->approval->handle($action, $subject, $by, $before, $change)->status === ApprovalStatus::Waiting) {
            return false;
        }

        $this->queue($action, $change, $by);

        return true;
    }

    /** @param  array<string, mixed>  $change  the approved request's "after" */
    public function queue(ApprovalAction $action, array $change, User $by): void
    {
        $at = $action === ApprovalAction::BulkSms ? $this->calendar->daytime() : null;

        foreach (array_chunk($change['ids'], self::PER_JOB) as $group) {
            ChangeCustomers::dispatch($action, $group, Arr::except($change, 'ids'), $by)->onQueue('low')->delay($at)->afterCommit();
        }
    }
}

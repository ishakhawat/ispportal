<?php

namespace App\Jobs;

use App\Actions\Customers\ChangeCustomerStatus;
use App\Actions\Packages\MoveCustomer;
use App\Actions\Sms\SendSms;
use App\Enums\ApprovalAction;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Support\Isolated;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use LogicException;

/** Changes one group of customers. Safe to run again, except an SMS: those already changed are skipped. */
class ChangeCustomers implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $change  reason, or the message of an SMS; from_id and to_id (packages) for a move
     */
    public function __construct(public ApprovalAction $action, public array $ids, public array $change, public User $by) {}

    /** Never twice for an SMS: customers would get it again. */
    public function tries(): int
    {
        return $this->action === ApprovalAction::BulkSms ? 1 : 3;
    }

    public function handle(ChangeCustomerStatus $status, MoveCustomer $move, SendSms $sms): void
    {
        $to = $this->action === ApprovalAction::BulkMove ? Package::query()->whereKey($this->change['to_id'])->firstOrFail() : null;

        $change = match ($this->action) {
            ApprovalAction::BulkSuspend => fn (Customer $customer) => $status->handle($customer, CustomerStatus::Suspended, $this->change['reason'], $this->by),
            ApprovalAction::BulkRestore => fn (Customer $customer) => $status->handle($customer, CustomerStatus::Active, $this->change['reason'], $this->by),
            ApprovalAction::BulkSms => fn (Customer $customer) => $sms->text($customer, $this->change['message']),
            ApprovalAction::BulkMove => fn (Customer $customer) => $move->handle($customer, $this->change['from_id'], $to, $this->change['reason'], $this->by),
            default => throw new LogicException("{$this->action->value} is not a change to many customers."),
        };

        foreach (Customer::query()->whereKey($this->ids)->with('package')->get() as $customer) {
            Isolated::run($customer, fn () => $change($customer));
        }
    }
}

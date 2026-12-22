<?php

namespace App\Actions\Billing;

use App\Actions\Radius\SyncRadiusLogin;
use App\Actions\Sms\SendSms;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LineKind;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Support\BillingCalendar;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Suspends a customer whose bill is past its grace days, and restores them once
 * nothing past grace is left unpaid. The late and reconnection fees (Settings ›
 * Billing rules) go on their next bill. Staff suspensions are never undone here.
 */
class BillingAccess
{
    public function __construct(
        private SyncRadiusLogin $radius,
        private SendSms $sms,
        private Settings $settings,
        private BillingCalendar $calendar,
    ) {}

    /** The last due date whose grace has ended today. */
    public function graceEndedFor(): string
    {
        return $this->calendar->today()->subDays((int) $this->settings->get(SettingGroup::Billing)['grace_days'])->toDateString();
    }

    public function suspend(Customer $customer, Invoice $overdue): void
    {
        DB::transaction(function () use ($customer, $overdue) {
            // Locked and read again: they may have paid since the job read its list.
            $overdue = Invoice::query()->lockForUpdate()->findOrFail($overdue->id);
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($overdue->status !== InvoiceStatus::Unpaid || $customer->status !== CustomerStatus::Active) {
                return;
            }

            $customer->forceFill(['status' => CustomerStatus::Suspended, 'suspended_unpaid' => true])->save();
            $this->radius->handle($customer);
            $this->fee($customer, LineKind::LateFee, 'late_fee', "Late payment fee for {$overdue->number}");

            AuditLog::record(AuditAction::CustomerSuspendedUnpaid, $customer, ['status' => CustomerStatus::Active->value], [
                'status' => CustomerStatus::Suspended->value,
                'invoice' => $overdue->number,
            ]);
            $this->sms->handle($customer, SmsEvent::Suspended, ['amount' => SendSms::amount($overdue->total)]);
        });
    }

    /** Call inside the payment's transaction. */
    public function restoreIfPaid(Customer $customer, ?User $by): void
    {
        $stillOverdue = Invoice::query()
            ->where('customer_id', $customer->id)
            ->where('status', InvoiceStatus::Unpaid)
            ->whereDate('due_at', '<=', $this->graceEndedFor())
            ->exists();

        if ($customer->status !== CustomerStatus::Suspended || ! $customer->suspended_unpaid || $stillOverdue) {
            return;
        }

        $customer->forceFill(['status' => CustomerStatus::Active])->save();
        $this->radius->handle($customer);
        $this->fee($customer, LineKind::Reconnection, 'reconnection_fee', 'Reconnection fee');

        AuditLog::record(AuditAction::CustomerRestoredPaid, $customer, ['status' => CustomerStatus::Suspended->value], ['status' => CustomerStatus::Active->value], $by);
        $this->sms->handle($customer, SmsEvent::Restored);
    }

    private function fee(Customer $customer, LineKind $kind, string $setting, string $description): void
    {
        $amount = (int) $this->settings->get(SettingGroup::Billing)[$setting];

        if ($amount > 0) {
            InvoiceLine::query()->create(['customer_id' => $customer->id, 'kind' => $kind, 'description' => $description, 'amount' => $amount]);
        }
    }
}

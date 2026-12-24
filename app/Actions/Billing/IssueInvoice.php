<?php

namespace App\Actions\Billing;

use App\Actions\Sms\SendSms;
use App\Enums\InvoiceStatus;
use App\Enums\LineKind;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\BillingCalendar;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Bills a customer for their next period: the package and any static IP (for
 * the days of a short first period only), plus charges and credits waiting from
 * mid-period changes. Credit larger than the bill waits for the next one, and a
 * bill with nothing to pay is paid at once. One bill per period and none while
 * one is unpaid, so it is safe to run again.
 */
class IssueInvoice
{
    /** Bills go out this many days before the customer's paid time runs out. */
    public const DAYS_BEFORE = 5;

    public function __construct(private BillingCalendar $calendar, private Settings $settings, private SendSms $sms) {}

    public function handle(Customer $customer): ?Invoice
    {
        // One open bill at a time: the next waits until this one is paid.
        if (Invoice::query()->where('customer_id', $customer->id)->where('status', InvoiceStatus::Unpaid)->exists()) {
            return null;
        }

        [$start, $end] = $this->calendar->nextPeriod($customer);

        if (Invoice::query()->where('customer_id', $customer->id)->whereDate('period_start', $start)->exists()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($customer, $start, $end) {
                $invoice = Invoice::query()->create([
                    'customer_id' => $customer->id,
                    'period_start' => $start,
                    'period_end' => $end,
                    // Pay before paid time runs out; a first bill is due today.
                    'due_at' => $start,
                    'status' => InvoiceStatus::Unpaid,
                    'currency' => $this->settings->currency(),
                    'subtotal' => 0,
                    'vat' => 0,
                    'total' => 0,
                ]);

                $period = $this->calendar->describeForBill($start, $end);
                $lines = [[LineKind::Package, "{$customer->package->name} · {$period}", $customer->package->price]];

                if ($customer->staticIp) {
                    $lines[] = [LineKind::StaticIp, "Static IP {$customer->staticIp->ip} · {$period}", $customer->staticIp->price];
                }

                foreach ($lines as [$kind, $description, $monthly]) {
                    $invoice->lines()->create([
                        'customer_id' => $customer->id,
                        'kind' => $kind,
                        'description' => $description,
                        'amount' => $this->calendar->prorate($monthly, $start, $end),
                    ]);
                }

                // Charges and credits from changes since the last bill.
                InvoiceLine::query()->where('customer_id', $customer->id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id]);

                $prefix = $this->settings->get(SettingGroup::Tax)['invoice_prefix'];
                $number = self::number($prefix, $start, $invoice->id);
                $subtotal = (int) $invoice->lines()->sum('amount');

                if ($subtotal < 0) {
                    $credit = ['customer_id' => $customer->id, 'kind' => LineKind::Credit];
                    $invoice->lines()->create([...$credit, 'description' => 'Credit moved to the next bill', 'amount' => -$subtotal]);
                    InvoiceLine::query()->create([...$credit, 'description' => "Credit left from {$number}", 'amount' => $subtotal]);
                    $subtotal = 0;
                }

                [$vat, $total] = $this->calendar->vat($subtotal);

                $invoice->update([
                    'number' => $number,
                    'subtotal' => $subtotal,
                    'vat' => $vat,
                    'total' => $total,
                    'reseller_margin' => min($total, $this->margin($customer, $start, $end)),
                    ...($total === 0 ? ['status' => InvoiceStatus::Paid, 'paid_at' => now()] : []),
                ]);

                if ($total === 0) {
                    $customer->forceFill(['expires_at' => $end])->save();

                    return $invoice;
                }

                $this->sms->handle($customer, SmsEvent::InvoiceIssued, [
                    'amount' => SendSms::amount($total),
                    'due_date' => $start->format('j M'),
                ]);

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Another run billed this period at the same moment.
            return null;
        }
    }

    /** "INV-2701-000123": the prefix, the year and month the bill starts, and its own number. */
    public static function number(string $prefix, CarbonImmutable $start, int $id): string
    {
        return sprintf('%s-%s-%06d', $prefix, $start->format('ym'), $id);
    }

    /**
     * The difference between the customer's and the reseller's price for this period.
     * shortcut: the package only; an upgrade in the middle of a month earns from the next bill.
     */
    private function margin(Customer $customer, CarbonImmutable $start, CarbonImmutable $end): int
    {
        $package = $customer->package;

        return $customer->reseller_id === null || $package->reseller_price === null
            ? 0
            : max(0, $this->calendar->prorate($package->price, $start, $end) - $this->calendar->prorate($package->reseller_price, $start, $end));
    }
}

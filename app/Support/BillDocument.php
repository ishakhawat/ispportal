<?php

namespace App\Support;

use App\Actions\Billing\IssueInvoice;
use App\Enums\InvoiceStatus;
use App\Enums\LineKind;
use App\Enums\SettingGroup;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;

/** One bill with its lines and payments, as staff and the customer both see and print it. */
class BillDocument
{
    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Invoice $invoice): array
    {
        $company = $this->settings->get(SettingGroup::Company);
        $tax = $this->settings->get(SettingGroup::Tax);
        $timezone = $this->settings->now()->getTimezone();
        // A bill keeps the currency it was issued in.
        $money = fn (int $amount) => Money::format($amount, $invoice->currency);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->state($this->calendar->today()),
            'period' => $this->calendar->describe($invoice->period_start, $invoice->period_end),
            'issued' => $invoice->created_at->timezone($timezone)->translatedFormat('j M Y'),
            'due' => $invoice->due_at->translatedFormat('j M Y'),
            'subtotal' => $money($invoice->subtotal),
            'vat' => $invoice->vat ? $money($invoice->vat) : null,
            // From the bill itself: the setting may have changed since it was issued.
            'vat_included' => $invoice->total === $invoice->subtotal,
            'total' => $money($invoice->total),
            'lines' => $invoice->lines->map(fn (InvoiceLine $line) => [
                'id' => $line->id,
                'description' => $line->description,
                'amount' => $money($line->amount),
            ]),
            'payments' => $invoice->payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'method' => $payment->method->label(),
                'reference' => $payment->reference ?? $payment->gateway_txn_id,
                'amount' => $money($payment->amount),
                'at' => $payment->paid_at->timezone($timezone)->translatedFormat('j M Y, g:i A'),
            ]),
            'customer' => [
                'name' => $invoice->customer->name,
                'code' => $invoice->customer->code,
                'phone' => $invoice->customer->phone,
                'address' => $invoice->customer->address,
            ],
            'company' => [
                'name' => $company['legal_name'] ?? $company['name'],
                'address' => $company['address'],
                'phone' => $company['phone'],
                'vat_number' => $invoice->vat ? $tax['vat_registration_no'] : null,
                'footer' => $tax['invoice_footer'],
            ],
        ];
    }

    /**
     * Next month's bill for a made-up customer, never saved: Settings › Tax shows it
     * with the tax and texts on the form.
     *
     * @return array<string, mixed>
     */
    public function example(int $price): array
    {
        $start = $this->calendar->today()->startOfMonth()->addMonth();
        $end = $start->addMonth();
        $period = $this->calendar->describeForBill($start, $end);

        $invoice = (new Invoice)->forceFill([
            'id' => 0,
            'number' => IssueInvoice::number($this->settings->get(SettingGroup::Tax)['invoice_prefix'], $start, 123),
            'period_start' => $start,
            'period_end' => $end,
            'due_at' => $start,
            'created_at' => $start->subDays(IssueInvoice::DAYS_BEFORE),
            'status' => InvoiceStatus::Unpaid,
            'currency' => $this->settings->currency(),
            'subtotal' => $price,
            'vat' => 0,
            'total' => $price,
        ]);
        $invoice->setRelation('payments', $invoice->newCollection());
        $invoice->setRelation('lines', $invoice->newCollection([
            (new InvoiceLine)->forceFill(['id' => 0, 'kind' => LineKind::Package, 'description' => "Home 20 Mbps · {$period}", 'amount' => $price]),
        ]));
        $invoice->setRelation('customer', (new Customer)->forceFill([
            'name' => 'Example customer', 'code' => 'C-00000', 'phone' => '01700000000', 'address' => 'Dhaka',
        ]));

        return $this->for($invoice);
    }
}

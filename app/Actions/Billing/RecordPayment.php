<?php

namespace App\Actions\Billing;

use App\Actions\Sms\SendSms;
use App\Enums\AuditAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\SmsEvent;
use App\Enums\WalletEntryKind;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pays an invoice in full and moves the customer's paid time to the end of its
 * period. The invoice row is locked, so it can never be paid twice. A customer
 * suspended for this bill gets back online. A reseller pays the bill less their margin
 * from their wallet; when their customer pays us, the margin goes into it.
 */
class RecordPayment
{
    public function __construct(private BillingAccess $access, private SendSms $sms, private AddWalletEntry $wallet) {}

    /**
     * @throws ValidationException when the invoice is already paid, or the wallet has too little
     */
    public function handle(Invoice $invoice, PaymentGateway $method, ?string $reference, ?User $receivedBy, ?string $gatewayTxnId = null): Payment
    {
        return DB::transaction(function () use ($invoice, $method, $reference, $receivedBy, $gatewayTxnId) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status === InvoiceStatus::Paid) {
                throw ValidationException::withMessages(['invoice' => __('Invoice :number is already paid.', ['number' => $invoice->number])]);
            }

            $payment = Payment::query()->create([
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'method' => $method,
                'amount' => $invoice->total,
                'reference' => $reference,
                'gateway_txn_id' => $gatewayTxnId,
                'received_by' => $receivedBy?->id,
                'paid_at' => now(),
            ]);

            $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => now()]);

            // Locked, so it is the customer as they are now: the suspension job may have just run.
            $customer = Customer::query()->lockForUpdate()->findOrFail($invoice->customer_id);

            if ($method === PaymentGateway::Wallet) {
                $this->wallet->handle((int) $customer->reseller_id, WalletEntryKind::Bill, $invoice->reseller_margin - $invoice->total, $receivedBy, $invoice);
            } elseif ($customer->reseller_id !== null && $invoice->reseller_margin > 0) {
                $this->wallet->handle($customer->reseller_id, WalletEntryKind::Commission, $invoice->reseller_margin, null, $invoice);
            }

            if ($customer->expires_at === null || $customer->expires_at->lessThan($invoice->period_end)) {
                $customer->forceFill(['expires_at' => $invoice->period_end])->save();
            }

            AuditLog::record(AuditAction::PaymentRecorded, $customer, null, [
                'invoice' => $invoice->number,
                'amount' => $invoice->total,
                'method' => $method->value,
                'paid_until' => $invoice->period_end->toDateString(),
            ], $receivedBy);

            $this->sms->handle($customer, SmsEvent::PaymentReceived, ['amount' => SendSms::amount($invoice->total)]);
            $this->access->restoreIfPaid($customer, $receivedBy);

            return $payment;
        });
    }
}

<?php

namespace App\Http\Controllers\Pay;

use App\Actions\Billing\StartCheckout;
use App\Enums\CheckoutStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuickPayRequest;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Support\BillingCalendar;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Pay a bill without signing in. Finding the bill needs the customer ID and
 * mobile number; after that every link is signed and expires, so a bill page
 * cannot be opened by changing a number in the address.
 */
class QuickPayController extends Controller
{
    private const LINK_MINUTES = 120;

    public function __construct(private BillingCalendar $calendar) {}

    public function find(): Response
    {
        return Inertia::render('pay/Find');
    }

    public function lookup(QuickPayRequest $request): RedirectResponse
    {
        $customer = $request->customer();

        if (! $customer) {
            return back()->withErrors(['code' => __('We could not find this customer ID with this mobile number.')])->onlyInput('code', 'phone');
        }

        $invoice = $customer->invoices()->where('status', InvoiceStatus::Unpaid)->oldest('due_at')->first();

        if (! $invoice) {
            Inertia::flash('pay_status', $customer->expires_at
                ? __('Nothing to pay. Your internet is paid until :date.', ['date' => $customer->expires_at->translatedFormat('j M Y')])
                : __('Nothing to pay right now.'));

            return back();
        }

        return redirect()->to(self::invoiceLink($invoice));
    }

    public function invoice(Invoice $invoice): Response
    {
        $invoice->load('customer');
        $methods = StartCheckout::methodsFor($invoice);

        return Inertia::render('pay/Invoice', [
            'invoice' => [
                'number' => $invoice->number,
                // First name only: the page may be open on a shared screen.
                'customer' => strtok($invoice->customer->name, ' ') ?: $invoice->customer->name,
                'code' => $invoice->customer->code,
                'period' => $this->calendar->describe($invoice->period_start, $invoice->period_end),
                'total' => Money::format($invoice->total, $invoice->currency),
                'due' => $invoice->due_at->translatedFormat('j M Y'),
                'status' => $invoice->state($this->calendar->today()),
            ],
            'methods' => array_map(fn (PaymentGateway $gateway) => [
                'value' => $gateway->value,
                'label' => $gateway->label(),
                'action' => URL::temporarySignedRoute('pay.start', now()->addMinutes(self::LINK_MINUTES), [$invoice, $gateway]),
            ], $methods),
        ]);
    }

    public function start(Invoice $invoice, PaymentGateway $gateway, StartCheckout $start): HttpResponse
    {
        return Inertia::location($start->handle($invoice, $gateway));
    }

    public function result(Checkout $checkout): Response
    {
        $checkout->load('invoice.customer');

        return Inertia::render('pay/Result', [
            'status' => $checkout->status->value,
            'reference' => $checkout->reference,
            'method' => $checkout->gateway->label(),
            'amount' => Money::format($checkout->amount, $checkout->currency),
            // Saved in English when the gateway told us by itself (IPN, re-check).
            'failure' => $checkout->failure ? __($checkout->failure) : null,
            'paidUntil' => $checkout->status === CheckoutStatus::Paid ? $checkout->invoice->customer->expires_at?->translatedFormat('j M Y') : null,
            'retry' => $checkout->invoice->status === InvoiceStatus::Unpaid ? self::invoiceLink($checkout->invoice) : null,
        ]);
    }

    public static function resultLink(Checkout $checkout): string
    {
        return URL::temporarySignedRoute('pay.result', now()->addMinutes(self::LINK_MINUTES), ['checkout' => $checkout]);
    }

    /** The bill's pay page; the customer portal sends its Pay buttons here too. */
    public static function invoiceLink(Invoice $invoice): string
    {
        return URL::temporarySignedRoute('pay.invoice', now()->addMinutes(self::LINK_MINUTES), ['invoice' => $invoice]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Approvals\RequestApproval;
use App\Actions\Billing\RecordPayment;
use App\Actions\Billing\RecordRefund;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\CheckoutStatus;
use App\Enums\CustomerStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\Scope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RecordPaymentRequest;
use App\Http\Requests\Admin\RecordRefundRequest;
use App\Models\Approval;
use App\Models\Checkout;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\WalletEntry;
use App\Support\BillDocument;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    /** The status filter's own values: unpaid bills past their due date, and every bill. */
    private const OVERDUE = 'overdue';

    private const ALL = 'all';

    public function __construct(private Settings $settings) {}

    public function index(Request $request, BillingCalendar $calendar): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['unpaid', 'paid', self::OVERDUE, self::ALL])],
        ]);
        // Money still to collect comes first.
        $status = $filters['status'] ?? InvoiceStatus::Unpaid->value;
        $today = $calendar->today();
        $unpaid = Invoice::visibleTo($actor)->where('status', InvoiceStatus::Unpaid);
        $overdue = (clone $unpaid)->whereDate('due_at', '<', $today);
        $collected = Payment::visibleTo($actor)
            ->where('paid_at', '>=', $today->startOfMonth()->utc());

        $unpaidTotal = (int) (clone $unpaid)->sum('total');
        $overdueTotal = (int) (clone $overdue)->sum('total');
        $counts = [
            'unpaid' => (clone $unpaid)->count(),
            'overdue' => (clone $overdue)->count(),
            'paid' => Invoice::visibleTo($actor)->where('status', InvoiceStatus::Paid)->count(),
        ];

        $invoices = (match ($status) {
            self::OVERDUE => (clone $overdue)->orderBy('due_at'),
            InvoiceStatus::Paid->value => Invoice::visibleTo($actor)->where('status', InvoiceStatus::Paid)->latest('paid_at'),
            self::ALL => Invoice::visibleTo($actor),
            default => (clone $unpaid)->orderBy('due_at'),
        })
            ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->where(fn (Builder $query) => $query
                ->where('number', 'like', "%{$text}%")
                ->orWhereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id'))))
            ->with(['customer:id,name,phone,status', 'payments:id,invoice_id,method'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Invoice $invoice) => $this->row($invoice, $today));

        return Inertia::render('admin/billing/Index', [
            'stats' => [
                'collected' => $this->short((int) (clone $collected)->sum('amount')),
                'payments' => (clone $collected)->count(),
                'unpaid' => $this->short($unpaidTotal),
                'overdue' => $this->short($overdueTotal),
                'not_late' => $this->short($unpaidTotal - $overdueTotal),
                'overdue_share' => $unpaidTotal > 0 ? $overdueTotal / $unpaidTotal : 0,
            ],
            'counts' => [...$counts, self::ALL => $counts['unpaid'] + $counts['paid']],
            'invoices' => $invoices,
            'canPay' => $this->mayTakeCash(),
            // shortcut: staff refund in the gateway's merchant panel and record it here; call the gateways' refund APIs when there are many a week.
            'refunds' => Checkout::visibleTo($actor)
                ->where('status', CheckoutStatus::RefundDue)
                ->with('customer:id,code,name')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (Checkout $checkout) => [
                    'id' => $checkout->id,
                    'reference' => $checkout->reference,
                    'transaction' => $checkout->gateway_txn_id,
                    'method' => $checkout->gateway->label(),
                    'amount' => Money::short($checkout->amount, $checkout->currency),
                    'customer' => ['id' => $checkout->customer->id, 'code' => $checkout->customer->code, 'name' => $checkout->customer->name],
                    'approval' => $this->refundApproval($checkout),
                ]),
            'canRefund' => Gate::allows('manage-refunds'),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $status],
        ]);
    }

    public function show(Request $request, Invoice $invoice, BillDocument $document): Response
    {
        Gate::authorize('view', $invoice->customer);
        $invoice->load(['customer', 'lines', 'payments.receiver:id,name']);
        $bill = $document->for($invoice);

        return Inertia::render('admin/billing/Show', [
            'bill' => [
                ...$bill,
                // Who took the cash is for staff only.
                'payments' => $bill['payments']->map(fn (array $payment, int $index) => [...$payment, 'by' => $invoice->payments[$index]->receiver?->name]),
            ],
            'customer' => ['id' => $invoice->customer->id, 'paid_until' => $invoice->customer->expires_at?->format('j M Y')],
            'canPay' => $this->mayTakeCash() && $invoice->status === InvoiceStatus::Unpaid,
            'wallet' => $this->wallet($invoice, $this->actor($request)),
        ]);
    }

    public function pay(RecordPaymentRequest $request, Invoice $invoice, RecordPayment $record): RedirectResponse
    {
        Gate::authorize('view', $invoice->customer);
        abort_unless($this->mayTakeCash(), 403);

        $record->handle($invoice, PaymentGateway::Cash, $request->validated('reference'), $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':amount received for :number.', [
            'amount' => $this->money($invoice->total, $invoice),
            'number' => $invoice->number,
        ])]);

        return back();
    }

    public function refund(RecordRefundRequest $request, Checkout $checkout, RecordRefund $record): RedirectResponse
    {
        Gate::authorize('view', $checkout->customer);

        $record->handle($checkout, $request->validated('reference'), $this->actor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refund of :amount to :name recorded.', [
            'amount' => Money::format($checkout->amount, $checkout->currency),
            'name' => $checkout->customer->name,
        ])]);

        return back();
    }

    /** A large refund needs a second person's yes before anyone sends the money. */
    public function askRefund(Request $request, Checkout $checkout, RequestApproval $ask): RedirectResponse
    {
        Gate::authorize('view', $checkout->customer);
        abort_unless($checkout->status === CheckoutStatus::RefundDue && $checkout->refundNeedsApproval(), 404);

        $approval = $ask->handle(ApprovalAction::Refund, $checkout, $this->actor($request), [], [
            'invoice' => $checkout->invoice->number,
            'amount' => $checkout->amount,
            'method' => $checkout->gateway->value,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $approval->status === ApprovalStatus::Waiting
            ? __('Asked for approval. Send the money only after someone says yes.')
            : __('Nobody else can approve refunds, so you can go ahead.')]);

        return back();
    }

    /** A reseller pays us from their wallet; the cash they take from a customer is their own. */
    private function mayTakeCash(): bool
    {
        return Gate::allows('manage-billing')
            && request()->user('web')?->role?->scope !== Scope::Own
            && PaymentMethod::for(PaymentGateway::Cash)->enabled;
    }

    /** @return array{cost: string, margin: string, balance: string, enough: bool}|null null unless their reseller is looking at an unpaid bill */
    private function wallet(Invoice $invoice, User $actor): ?array
    {
        if ($invoice->status !== InvoiceStatus::Unpaid || $actor->role?->scope !== Scope::Own || $invoice->customer->reseller_id !== $actor->id) {
            return null;
        }

        $cost = $invoice->total - $invoice->reseller_margin;
        $balance = WalletEntry::balance($actor->id);

        return [
            'cost' => $this->money($cost, $invoice),
            'margin' => $this->money($invoice->reseller_margin, $invoice),
            'balance' => $this->money($balance, $invoice),
            'enough' => $balance >= $cost,
        ];
    }

    /** @return array{status: string, by: string|null}|null null when nobody has to approve it */
    private function refundApproval(Checkout $checkout): ?array
    {
        if (! $checkout->refundNeedsApproval()) {
            return null;
        }

        $approval = Approval::latestFor($checkout, ApprovalAction::Refund);

        return ['status' => $approval->status->value ?? 'none', 'by' => $approval?->requester->name];
    }

    /** @return array<string, mixed> a bill in the list */
    private function row(Invoice $invoice, CarbonImmutable $today): array
    {
        $customer = $invoice->customer;
        $payment = $invoice->payments->last();

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'customer' => [
                ...$customer->only(['id', 'name', 'phone']),
                // Said only when it is not the usual.
                'status' => $customer->status === CustomerStatus::Active ? null : ['value' => $customer->status->value, 'label' => $customer->status->label(), 'tone' => $customer->status->tone()],
            ],
            'total' => $this->short($invoice->total, $invoice),
            'due' => $invoice->due_at->format('j M Y'),
            // Below zero when it is not due yet.
            'days_late' => (int) CarbonImmutable::parse($invoice->due_at->toDateString())->diffInDays($today->toDateString()),
            'paid' => $invoice->status === InvoiceStatus::Paid ? [
                'at' => $invoice->paid_at?->timezone($today->getTimezone())->format('j M Y'),
                // A bill of zero is paid without a payment.
                'method' => $payment?->method->label(),
            ] : null,
        ];
    }

    /** A bill keeps the currency it was issued in. */
    private function money(int $amount, ?Invoice $invoice = null): string
    {
        return Money::format($amount, $invoice->currency ?? $this->settings->currency());
    }

    /** As money(), without ".00": for lists. */
    private function short(int $amount, ?Invoice $invoice = null): string
    {
        return Money::short($amount, $invoice->currency ?? $this->settings->currency());
    }
}

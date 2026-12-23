<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Approvals\RequestApproval;
use App\Actions\Billing\RecordPayment;
use App\Actions\Billing\RecordRefund;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\CheckoutStatus;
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
use App\Models\User;
use App\Models\WalletEntry;
use App\Support\BillDocument;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    /** The status filter's own value for unpaid bills past their due date. */
    private const OVERDUE = 'overdue';

    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:unpaid,paid,'.self::OVERDUE],
        ]);
        $today = $this->calendar->today()->toDateString();
        $unpaid = Invoice::visibleTo($actor)->where('status', InvoiceStatus::Unpaid);
        $overdue = (clone $unpaid)->whereDate('due_at', '<', $today);
        $collected = Payment::visibleTo($actor)
            ->where('paid_at', '>=', $this->calendar->today()->startOfMonth()->utc());

        $invoices = Invoice::visibleTo($actor)
            ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->whereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id')))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $status === self::OVERDUE
                ? $query->where('status', InvoiceStatus::Unpaid)->whereDate('due_at', '<', $today)
                : $query->where('status', $status))
            ->with('customer:id,code,name')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Invoice $invoice) => $this->row($invoice));

        return Inertia::render('admin/billing/Index', [
            'stats' => [
                'collected' => $this->money((int) (clone $collected)->sum('amount')),
                'payments' => (clone $collected)->count(),
                'unpaid' => $this->money((int) (clone $unpaid)->sum('total')),
                'unpaid_count' => (clone $unpaid)->count(),
                'overdue' => $this->money((int) (clone $overdue)->sum('total')),
                'overdue_count' => (clone $overdue)->count(),
            ],
            'invoices' => $invoices,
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
                    'amount' => Money::format($checkout->amount, $checkout->currency),
                    'customer' => ['id' => $checkout->customer->id, 'code' => $checkout->customer->code, 'name' => $checkout->customer->name],
                    'approval' => $this->refundApproval($checkout),
                ]),
            'canRefund' => Gate::allows('manage-refunds'),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? ''],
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
        return Gate::allows('manage-billing') && request()->user('web')?->role?->scope !== Scope::Own;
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

    /**
     * @return array{id: int, number: string|null, customer: array{id: int, code: string|null, name: string}, total: string, due: string, status: array{value: string, label: string, tone: string}}
     */
    private function row(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'customer' => ['id' => $invoice->customer->id, 'code' => $invoice->customer->code, 'name' => $invoice->customer->name],
            'total' => $this->money($invoice->total, $invoice),
            'due' => $invoice->due_at->format('j M Y'),
            'status' => $invoice->state($this->calendar->today()),
        ];
    }

    /** A bill keeps the currency it was issued in. */
    private function money(int $amount, ?Invoice $invoice = null): string
    {
        return Money::format($amount, $invoice->currency ?? $this->settings->currency());
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}

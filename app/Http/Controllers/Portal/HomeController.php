<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Enums\InvoiceStatus;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pay\QuickPayController;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Package;
use App\Support\BillDocument;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use App\Support\StaffVisit;
use App\Support\UsageHistory;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in customer's overview and bills. Pay buttons lead to the same pay page as quick pay. */
class HomeController extends Controller
{
    public function __construct(private BillingCalendar $calendar) {}

    public function show(#[CurrentUser('customer')] Customer $customer, Settings $settings, UsageHistory $usage): Response
    {
        $customer->load('package');
        $due = $customer->invoices()->where('status', InvoiceStatus::Unpaid)->oldest('due_at')->first();

        return Inertia::render('portal/Home', [
            'account' => [
                'name' => $customer->name,
                'status' => ['value' => $customer->status->value, 'label' => $customer->status->label(), 'tone' => $customer->status->tone()],
                'package' => $customer->package->name,
                'speed' => Package::mbps($customer->package->download_kbps).' / '.Package::mbps($customer->package->upload_kbps),
                'paid_until' => $customer->expires_at?->translatedFormat('j M Y'),
                'connection' => $customer->connection_type->label(),
                'username' => $customer->connection_type === ConnectionType::Pppoe ? $customer->pppoe_username : null,
            ],
            'due' => $due ? $this->row($due) : null,
            'invoices' => $customer->invoices()->latest('period_start')->limit(4)->get()->map(fn (Invoice $invoice) => $this->row($invoice)),
            'usedThisMonth' => $usage->thisMonth($customer),
            'fairUse' => $usage->fairUse($customer),
            'hotline' => $settings->get(SettingGroup::Company)['phone'],
        ]);
    }

    public function bills(#[CurrentUser('customer')] Customer $customer): Response
    {
        return Inertia::render('portal/Bills', [
            'invoices' => $customer->invoices()->latest('period_start')->paginate(12)->through(fn (Invoice $invoice) => $this->row($invoice)),
        ]);
    }

    /** The bill, or its receipt once paid, to read or print. */
    public function bill(#[CurrentUser('customer')] Customer $customer, Invoice $invoice, BillDocument $document): Response
    {
        abort_unless($invoice->customer_id === $customer->id, 404);

        return Inertia::render('portal/Bill', ['bill' => $document->for($invoice->load(['customer', 'lines', 'payments']))]);
    }

    public function pay(#[CurrentUser('customer')] Customer $customer, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->customer_id === $customer->id, 404);

        if ($invoice->status !== InvoiceStatus::Unpaid) {
            return to_route('portal.bills');
        }

        // The payment itself comes back from the gateway, often without a name.
        if (StaffVisit::staff()) {
            AuditLog::record(AuditAction::PaymentStarted, $customer, null, ['invoice' => $invoice->number, 'amount' => $invoice->total, 'by' => StaffVisit::by()]);
        }

        return redirect()->to(QuickPayController::invoiceLink($invoice));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'period' => $this->calendar->describe($invoice->period_start, $invoice->period_end),
            'total' => Money::format($invoice->total, $invoice->currency),
            'due' => $invoice->due_at->translatedFormat('j M Y'),
            'paid' => $invoice->paid_at?->timezone($this->calendar->today()->getTimezone())->translatedFormat('j M Y'),
            'status' => $invoice->state($this->calendar->today()),
        ];
    }
}

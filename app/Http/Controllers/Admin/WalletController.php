<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Billing\AddWalletEntry;
use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\Scope;
use App\Enums\WalletEntryKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\WalletEntryRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletEntry;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resellers pay ahead: staff add the money, and the reseller pays their customers'
 * bills from it at the reseller price. A reseller sees only their own wallet.
 */
class WalletController extends Controller
{
    /** What a bill costs the reseller. */
    private const RESELLER_PRICE = 'invoices.total - invoices.reseller_margin';

    public function __construct(private Settings $settings) {}

    public function index(Request $request, BillingCalendar $calendar): Response|RedirectResponse
    {
        $actor = $this->actor($request);

        if ($actor->role?->scope === Scope::Own) {
            return to_route('admin.wallets.show', $actor);
        }

        // shortcut: all resellers at once, so search and totals need no query; add pages above ~500.
        $resellers = $this->resellersWithFigures()->sortByDesc(fn (User $reseller) => $this->missing($reseller) !== null);
        $timezone = $calendar->today()->getTimezone();

        return Inertia::render('admin/wallets/Index', [
            'totals' => [
                'balance' => $this->money((int) $resellers->sum('balance')),
                'unpaid' => $this->money((int) $resellers->sum('unpaid')),
                'bills' => (int) $resellers->sum('bills'),
            ],
            'resellers' => $resellers->values()->map(fn (User $reseller) => [
                ...$this->wallet($reseller, (int) $reseller->getAttribute('balance'), (int) $reseller->getAttribute('unpaid')),
                'active' => $reseller->is_active,
                'customers' => (int) $reseller->getAttribute('customers'),
                'bills' => (int) $reseller->getAttribute('bills'),
                'last_top_up' => ($at = $reseller->getAttribute('last_top_up')) ? CarbonImmutable::parse($at, 'UTC')->timezone($timezone)->format('j M Y') : null,
                'needs_top_up' => $this->missing($reseller) !== null,
                'missing' => ($missing = $this->missing($reseller)) ? $this->money($missing) : null,
                'can_change' => Gate::allows('manage-wallets') && ! $reseller->is($actor),
            ]),
            'types' => WalletEntryRequest::types(),
            'currency' => $this->settings->currency()->symbol(),
        ]);
    }

    public function show(Request $request, User $reseller, BillingCalendar $calendar): Response
    {
        $this->authorizeSee($this->actor($request), $reseller);
        $month = $calendar->today()->startOfMonth()->utc();
        $timezone = $calendar->today()->getTimezone();
        $entries = WalletEntry::query()->where('reseller_id', $reseller->id);
        $earned = (clone $entries)->whereNotNull('invoice_id')->where('wallet_entries.created_at', '>=', $month)
            ->join('invoices', 'invoices.id', '=', 'wallet_entries.invoice_id')
            ->sum('invoices.reseller_margin');

        $unpaid = (int) self::unpaidBills()->where('customers.reseller_id', $reseller->id)->sum(DB::raw(self::RESELLER_PRICE));

        return Inertia::render('admin/wallets/Show', [
            'reseller' => $this->wallet($reseller, WalletEntry::balance($reseller->id), $unpaid),
            'mine' => $reseller->id === $this->actor($request)->id,
            'stats' => [
                'earned' => $this->money((int) $earned),
            ],
            'entries' => (clone $entries)
                ->with(['invoice:id,number,customer_id', 'invoice.customer:id,name', 'creator:id,name'])
                ->latest('id')
                ->paginate(25)
                ->through(fn (WalletEntry $entry) => [
                    'id' => $entry->id,
                    'kind' => $entry->kind->label(),
                    'amount' => $this->money($entry->amount),
                    'out' => $entry->amount < 0,
                    'invoice' => $entry->invoice ? ['id' => $entry->invoice->id, 'number' => $entry->invoice->number, 'customer' => $entry->invoice->customer->name] : null,
                    'note' => implode(' · ', array_filter([$entry->reference, $entry->note])),
                    'by' => $entry->creator?->name,
                    'at' => $entry->created_at->timezone($timezone)->format('j M Y, g:i A'),
                ]),
            'canChange' => Gate::allows('manage-wallets') && $reseller->id !== $this->actor($request)->id,
            'types' => WalletEntryRequest::types(),
            'currency' => $this->settings->currency()->symbol(),
        ]);
    }

    public function store(WalletEntryRequest $request, User $reseller, AddWalletEntry $add): RedirectResponse
    {
        // Nobody fills their own wallet.
        abort_if($reseller->id === $this->actor($request)->id || ! self::resellers()->whereKey($reseller->id)->exists(), 403);

        $add->handle($reseller->id, $request->kind(), $request->amount(), $this->actor($request), null, $request->validated('note'), $request->kind() === WalletEntryKind::TopUp ? $request->validated('reference') : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Wallet of :name updated.', ['name' => $reseller->name])]);

        return back();
    }

    /** A reseller pays their customer's bill from their own wallet. */
    public function pay(Request $request, Invoice $invoice, RecordPayment $record): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->role?->scope === Scope::Own && $invoice->customer->reseller_id === $actor->id, 403);

        $record->handle($invoice, PaymentGateway::Wallet, null, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Bill :number paid from your wallet.', ['number' => $invoice->number])]);

        return back();
    }

    /**
     * Staff with a reseller role, and anyone who still has a wallet.
     *
     * @return Builder<User>
     */
    private static function resellers(): Builder
    {
        return User::query()->where(fn (Builder $query) => $query
            ->whereHas('role', fn (Builder $role) => $role->where('scope', Scope::Own))
            ->orWhereIn('id', WalletEntry::query()->select('reseller_id')));
    }

    /** @return Collection<int, User> each with balance, unpaid, bills, customers and last_top_up */
    private function resellersWithFigures(): Collection
    {
        $entries = fn (): Builder => WalletEntry::query()->whereColumn('reseller_id', 'users.id');
        $unpaid = fn (): Builder => self::unpaidBills()->whereColumn('customers.reseller_id', 'users.id');

        return self::resellers()
            ->select('users.*')
            ->selectSub($entries()->selectRaw('coalesce(sum(amount), 0)'), 'balance')
            ->selectSub($entries()->where('kind', WalletEntryKind::TopUp)->selectRaw('max(created_at)'), 'last_top_up')
            ->selectSub($unpaid()->selectRaw('coalesce(sum('.self::RESELLER_PRICE.'), 0)'), 'unpaid')
            ->selectSub($unpaid()->selectRaw('count(*)'), 'bills')
            ->selectSub(Customer::query()->selectRaw('count(*)')->whereColumn('reseller_id', 'users.id'), 'customers')
            ->orderBy('name')
            ->get();
    }

    /** @return Builder<Invoice> */
    private static function unpaidBills(): Builder
    {
        return Invoice::query()->join('customers', 'customers.id', '=', 'invoices.customer_id')->where('invoices.status', InvoiceStatus::Unpaid);
    }

    /** What an active reseller is short of to pay every bill; 0 when only the wallet is empty, null when all is well. */
    private function missing(User $reseller): ?int
    {
        $balance = (int) $reseller->getAttribute('balance');
        $missing = max(0, (int) $reseller->getAttribute('unpaid') - $balance);

        return $reseller->is_active && ($missing > 0 || $balance <= 0) ? $missing : null;
    }

    /** @return array{id: int, name: string, balance: string, balance_minor: int, unpaid: string} what the "Add money" window shows */
    private function wallet(User $reseller, int $balance, int $unpaid): array
    {
        return [
            'id' => $reseller->id,
            'name' => $reseller->name,
            'balance' => $this->money($balance),
            'balance_minor' => $balance,
            'unpaid' => $this->money($unpaid),
        ];
    }

    private function authorizeSee(User $actor, User $reseller): void
    {
        abort_unless($actor->role?->scope === Scope::Own
            ? $actor->id === $reseller->id
            : self::resellers()->whereKey($reseller->id)->exists(), 403);
    }

    private function money(int $amount): string
    {
        return ($amount < 0 ? '−' : '').Money::short(abs($amount), $this->settings->currency());
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Billing\AddWalletEntry;
use App\Actions\Billing\RecordPayment;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resellers pay ahead: staff add the money, and the reseller pays their customers'
 * bills from it at the reseller price. A reseller sees only their own wallet.
 */
class WalletController extends Controller
{
    public function __construct(private Settings $settings, private BillingCalendar $calendar) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $actor = $this->actor($request);

        if ($actor->role?->scope === Scope::Own) {
            return to_route('admin.wallets.show', $actor);
        }

        return Inertia::render('admin/wallets/Index', [
            'resellers' => self::resellers()
                ->select('users.*')
                ->selectSub(WalletEntry::query()->selectRaw('coalesce(sum(amount), 0)')->whereColumn('reseller_id', 'users.id'), 'balance')
                ->selectSub(Customer::query()->selectRaw('count(*)')->whereColumn('reseller_id', 'users.id'), 'customers')
                ->orderBy('name')
                ->paginate(25)
                ->through(fn (User $reseller) => [
                    'id' => $reseller->id,
                    'name' => $reseller->name,
                    'active' => $reseller->is_active,
                    'customers' => (int) $reseller->getAttribute('customers'),
                    'balance' => $this->money((int) $reseller->getAttribute('balance')),
                    'low' => (int) $reseller->getAttribute('balance') <= 0,
                ]),
        ]);
    }

    public function show(Request $request, User $reseller): Response
    {
        $this->authorizeSee($this->actor($request), $reseller);
        $month = $this->calendar->today()->startOfMonth()->utc();
        $timezone = $this->calendar->today()->getTimezone();
        $entries = WalletEntry::query()->where('reseller_id', $reseller->id);
        $earned = (clone $entries)->whereNotNull('invoice_id')->where('wallet_entries.created_at', '>=', $month)
            ->join('invoices', 'invoices.id', '=', 'wallet_entries.invoice_id')
            ->sum('invoices.reseller_margin');

        return Inertia::render('admin/wallets/Show', [
            'reseller' => ['id' => $reseller->id, 'name' => $reseller->name],
            'mine' => $reseller->id === $this->actor($request)->id,
            'stats' => [
                'balance' => $this->money(WalletEntry::balance($reseller->id)),
                'earned' => $this->money((int) $earned),
                'to_pay' => $this->money((int) Invoice::query()->where('status', 'unpaid')->whereIn('customer_id', Customer::query()->where('reseller_id', $reseller->id)->select('id'))->selectRaw('coalesce(sum(total - reseller_margin), 0) as due')->value('due')),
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
                    'at' => $entry->created_at->timezone($timezone)->format('j M Y, g:i a'),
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

    private function authorizeSee(User $actor, User $reseller): void
    {
        abort_unless($actor->role?->scope === Scope::Own
            ? $actor->id === $reseller->id
            : self::resellers()->whereKey($reseller->id)->exists(), 403);
    }

    private function money(int $amount): string
    {
        return ($amount < 0 ? '−' : '').Money::format(abs($amount), $this->settings->currency());
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}

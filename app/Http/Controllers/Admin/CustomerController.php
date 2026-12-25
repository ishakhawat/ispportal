<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Customers\ChangeManyCustomers;
use App\Actions\Customers\SaveCustomer;
use App\Actions\Customers\StoreKycDocument;
use App\Actions\Network\KickCustomer;
use App\Enums\ApprovalAction;
use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\FieldJobType;
use App\Enums\InvoiceStatus;
use App\Enums\KycDocument;
use App\Enums\PackageStatus;
use App\Enums\Scope;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignStaticIpRequest;
use App\Http\Requests\Admin\ChangeCustomersRequest;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\FieldJob;
use App\Models\Invoice;
use App\Models\IpBlock;
use App\Models\Package;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\User;
use App\Network\RouterError;
use App\Support\BillingCalendar;
use App\Support\LineStatus;
use App\Support\Money;
use App\Support\PopSessions;
use App\Support\Settings;
use App\Support\StaffVisit;
use App\Support\UsageHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CustomerController extends Controller
{
    public function __construct(private readonly Settings $settings, private readonly BillingCalendar $calendar, private readonly PopSessions $sessions, private readonly LineStatus $lines) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate(ChangeCustomersRequest::filters());

        $bulk = $this->bulkActions($actor);

        $customers = $this->matching($actor, $filters)
            ->with(['package:id,name', 'pop:id,name'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();
        $lines = $this->lines->of($customers->getCollection());
        $bills = Gate::allows('view-billing') ? $this->billNotes($customers->getCollection()) : [];
        $maySuspend = Gate::allows('manage-suspend');
        $customers->through(fn (Customer $customer) => [
            'id' => $customer->id,
            'code' => $customer->code,
            'name' => $customer->name,
            'login' => $this->login($customer),
            'package' => $customer->package->name,
            'pop' => $customer->pop->name,
            'line' => $lines[$customer->id],
            'bill' => $bills[$customer->id] ?? null,
            'bulk' => array_column(array_filter($bulk, fn (ApprovalAction $action) => $action->fits($customer->status, $customer->suspended_unpaid)), 'value'),
            'canKick' => $maySuspend && $this->canBeKicked($customer),
        ]);

        /** @var array<string, int> $counts */
        $counts = Customer::visibleTo($actor)->toBase()
            ->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($total) => (int) $total)->all();

        return Inertia::render('admin/customers/Index', [
            'customers' => $customers,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'pop' => (string) ($filters['pop'] ?? ''),
            ],
            'total' => array_sum($counts),
            'counts' => $counts,
            // Looks through every open session, so the page skips it while someone types a search.
            'offline' => fn () => $this->matching($actor, ['status' => ChangeCustomersRequest::OFFLINE])->count(),
            'ending' => Customer::visibleTo($actor)->endingSoon($this->calendar->today())->count(),
            'statuses' => CustomerStatus::options(),
            'pops' => Pop::options($actor),
            'canCreate' => $actor->can('create', Customer::class),
            // As CustomerPolicy::openPortal, for everyone listed: they are all visible to this person.
            'canOpenPortal' => $actor->can('create', Customer::class) && Gate::allows('view-billing'),
            // For "select all"; empty hides the tick boxes.
            'bulk' => (object) $this->bulkCounts($actor, $filters, $bulk),
            'bulkLimit' => ChangeManyCustomers::WITHOUT_APPROVAL,
        ]);
    }

    /** Suspends, restores or texts the ticked customers, or all that match the filters. */
    public function change(ChangeCustomersRequest $request, ApprovalAction $action, ChangeManyCustomers $change): RedirectResponse
    {
        $actor = $this->actor($request);
        abort_unless(in_array($action, $this->bulkActions($actor), true), 403);

        $all = $request->boolean('all');
        $customers = $this->matching($actor, $all ? $request->validated() : [])
            ->when(! $all, fn (Builder $query) => $query->whereKey($request->validated('ids')))
            // Plain rows: as models, tens of thousands of customers use up PHP's memory.
            ->orderBy('id')->toBase()->get(['id', 'phone', 'status', 'suspended_unpaid'])
            ->filter(fn (stdClass $row) => $action->fits(CustomerStatus::from($row->status), (bool) $row->suspended_unpaid));
        // One SMS to a person, however many connections they have.
        $ids = array_values(($action === ApprovalAction::BulkSms ? $customers->unique('phone') : $customers)->pluck('id')->map(intval(...))->all());

        if ($ids === []) {
            return back()->withErrors(['ids' => __('This no longer applies to any of these customers.')]);
        }

        $details = $request->safe()->only(['reason', 'message']);
        $done = $change->handle($action, $actor, $ids, [], $details, $actor);

        if ($done && $action === ApprovalAction::BulkSms) {
            AuditLog::record(AuditAction::SmsSent, $actor, null, ['customers' => count($ids), ...$details]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => match (true) {
            ! $done => __('Asked for approval: :what, :count.', ['what' => lcfirst($action->label()), 'count' => trans_choice('1 customer|:count customers', count($ids))]),
            $action === ApprovalAction::BulkSms && ! $this->calendar->isDaytime() => __('The SMS goes out at 9 AM.'),
            $action === ApprovalAction::BulkSms => __('Sending the SMS to :count.', ['count' => trans_choice('1 customer|:count customers', count($ids))]),
            count($ids) > ChangeManyCustomers::WITHOUT_APPROVAL => __('Started. This takes a few minutes.'),
            default => __(':count :done.', ['count' => trans_choice('1 customer|:count customers', count($ids)), 'done' => $action === ApprovalAction::BulkSuspend ? __('suspended') : __('restored')]),
        }]);

        return back();
    }

    /**
     * What this staff member may do to the customers they tick.
     *
     * @return list<ApprovalAction>
     */
    private function bulkActions(User $actor): array
    {
        return array_values(array_filter(ApprovalAction::ON_CUSTOMER_LIST, fn (ApprovalAction $action) => match (true) {
            ! $actor->can('create', Customer::class) => false,
            // The company pays for every SMS, so resellers do not send them.
            $action === ApprovalAction::BulkSms => $actor->role?->scope !== Scope::Own,
            default => $actor->can('manage-suspend'),
        }));
    }

    /**
     * How many customers matching the filters each action is for.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<ApprovalAction>  $actions
     * @return array<string, int>
     */
    private function bulkCounts(User $actor, array $filters, array $actions): array
    {
        $groups = $this->matching($actor, $filters)->toBase()
            ->selectRaw('status, suspended_unpaid, count(*) as total')
            ->groupBy('status', 'suspended_unpaid')->get();

        return collect($actions)->mapWithKeys(fn (ApprovalAction $action) => [$action->value => (int) $groups
            ->filter(fn (object $group) => $action->fits(CustomerStatus::from($group->status), (bool) $group->suspended_unpaid))
            ->sum('total')])->all();
    }

    /**
     * The list's customers.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Customer>
     */
    private function matching(User $actor, array $filters): Builder
    {
        return Customer::visibleTo($actor)
            ->search($filters['search'] ?? null)
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => match ($status) {
                ChangeCustomersRequest::OFFLINE => $query->whereIn('id', $this->sessions->offline()->select('customers.id')),
                ChangeCustomersRequest::ENDING => $query->endingSoon($this->calendar->today()),
                default => $query->where('status', $status),
            })
            ->when($filters['pop'] ?? null, fn (Builder $query, int|string $pop) => $query->where('pop_id', $pop));
    }

    /**
     * What each customer owes and since when, or until when they have paid.
     *
     * @param  Collection<int, Customer>  $customers
     * @return array<int, array{label: string, tone: string}> by customer id
     */
    private function billNotes(Collection $customers): array
    {
        $today = CarbonImmutable::parse($this->calendar->today()->toDateString());
        // One open bill at a time (IssueInvoice), so there is nothing to add up.
        $unpaid = Invoice::query()->whereIn('customer_id', $customers->modelKeys())->where('status', InvoiceStatus::Unpaid)
            ->get(['customer_id', 'total', 'currency', 'due_at'])->keyBy('customer_id');

        return $customers->mapWithKeys(function (Customer $customer) use ($today, $unpaid) {
            $bill = $unpaid->get($customer->id);

            if (! $bill) {
                return [$customer->id => [
                    'label' => $customer->expires_at ? __('Paid until :date', ['date' => $customer->expires_at->format('j M Y')]) : __('No bill yet'),
                    'tone' => 'neutral',
                ]];
            }

            $amount = Money::short($bill->total, $bill->currency);
            $days = (int) $today->diffInDays(CarbonImmutable::parse($bill->due_at->toDateString()));

            return [$customer->id => match (true) {
                $days < 0 => ['label' => __(':amount, :days late', ['amount' => $amount, 'days' => trans_choice('1 day|:count days', -$days)]), 'tone' => 'danger'],
                $days === 0 => ['label' => __(':amount, due today', ['amount' => $amount]), 'tone' => 'warning'],
                default => ['label' => __(':amount, due in :days', ['amount' => $amount, 'days' => trans_choice('1 day|:count days', $days)]), 'tone' => 'warning'],
            }];
        })->all();
    }

    public function create(Request $request): Response
    {
        return $this->form($request);
    }

    public function store(SaveCustomerRequest $request, SaveCustomer $save): RedirectResponse
    {
        [$customer, $password] = $save->handle($request->values(), $request->documents(), $request->input('reason'), $this->actor($request));

        return $this->saved($customer, $password, __('Customer :name added.', ['name' => $customer->name]));
    }

    public function show(Request $request, Customer $customer, UsageHistory $usage): Response
    {
        $customer->load(['package', 'pop.region', 'reseller:id,name', 'kycVerifier:id,name', 'staticIp.block.router']);
        $canManageIps = Gate::allows('manage-network');
        $canEdit = $this->actor($request)->can('update', $customer);

        return Inertia::render('admin/customers/Show', [
            'customer' => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                ...$customer->only(['latitude', 'longitude', 'fiber_port', 'drop_length']),
                'fiber_box' => $customer->fiberBox?->only(['id', 'code']),
                'status' => $this->status($customer->status),
                'connection_type' => $customer->connection_type->label(),
                'pppoe_username' => $customer->pppoe_username,
                'mac_address' => $customer->mac_address,
                'package' => [
                    'name' => $customer->package->name,
                    'speed' => round($customer->package->download_kbps / 1000, 1).'M / '.round($customer->package->upload_kbps / 1000, 1).'M',
                    'price' => Money::short($customer->package->price, $this->settings->currency()),
                ],
                'used_this_month' => $usage->thisMonth($customer),
                'fair_use' => $usage->fairUse($customer),
                'pop' => $customer->pop->name,
                'region' => $customer->pop->region->name,
                'reseller' => $customer->reseller?->name,
                'since' => $customer->created_at->timezone($this->calendar->today()->getTimezone())->format('j M Y'),
                'kyc' => $this->kyc($customer),
            ],
            // Online or why not, as on the list.
            'line' => $this->lines->of(collect([$customer]))[$customer->id],
            'canEdit' => $canEdit,
            'canKick' => Gate::allows('manage-suspend') && $this->canBeKicked($customer),
            'canOpenPortal' => $this->actor($request)->can('openPortal', $customer),
            'staticIp' => $this->staticIp($customer),
            'ipBlocks' => $canManageIps && ! $customer->staticIp ? $this->ipBlocksFor($customer) : [],
            'canManageIps' => $canManageIps,
            'canSeeNetwork' => Gate::allows('view-network'),
            'currency' => $this->settings->currency()->symbol(),
            'restDays' => IpBlock::REST_DAYS,
            'billing' => Gate::allows('view-billing') ? $this->billing($customer) : null,
            'jobs' => $this->fieldJobs($customer, $this->actor($request)),
            'tickets' => $this->tickets($customer),
            // For the "New ticket" window.
            'ticketKinds' => $canEdit ? TicketCategory::options() : [],
        ]);
    }

    /** Staff use the customer's own portal, with everything they do there under their name. */
    public function openPortal(Request $request, Customer $customer): SymfonyResponse
    {
        AuditLog::record(AuditAction::PortalOpened, $customer);
        StaffVisit::start($this->actor($request), $customer);

        // A full page load: the portal may be in Bangla.
        return Inertia::location(route('portal.home'));
    }

    /**
     * Paid time and the latest bills.
     *
     * @return array<string, mixed>
     */
    private function billing(Customer $customer): array
    {
        $today = $this->calendar->today();

        return [
            'note' => $this->billNotes(new Collection([$customer]))[$customer->id],
            'paid_until' => $customer->expires_at?->format('j M Y'),
            'invoices' => $customer->invoices()->latest('id')->limit(6)->get()->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'period' => $this->calendar->describe($invoice->period_start, $invoice->period_end),
                'total' => Money::short($invoice->total, $invoice->currency),
                'status' => $invoice->state($today),
            ]),
        ];
    }

    public function edit(Request $request, Customer $customer): Response
    {
        return $this->form($request, $customer);
    }

    public function update(SaveCustomerRequest $request, Customer $customer, SaveCustomer $save): RedirectResponse
    {
        [, $password] = $save->handle($request->values(), $request->documents(), $request->input('reason'), $this->actor($request), $customer);

        return $this->saved($customer, $password, __('Changes to :name saved.', ['name' => $customer->name]));
    }

    /** A KYC image, decrypted for staff who may see this customer. Never cached. */
    public function document(Customer $customer, KycDocument $document, StoreKycDocument $documents): HttpResponse
    {
        $path = $customer->getAttribute($document->value);
        abort_unless(is_string($path), 404);

        return response($documents->read($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The newest technician jobs, and what the "Send a technician" window needs.
     *
     * @return array<string, mixed>
     */
    private function fieldJobs(Customer $customer, User $actor): array
    {
        $canPlan = $actor->can('update', $customer);

        return [
            'latest' => FieldJob::visibleTo($actor)->where('customer_id', $customer->id)->with('technician:id,name')->latest('id')->limit(5)->get()
                ->map(fn (FieldJob $job) => $job->summary($this->calendar->today()->toDateString())),
            'canPlan' => $canPlan,
            'types' => FieldJobType::options(),
            'type' => $customer->status === CustomerStatus::Pending ? FieldJobType::Installation->value : FieldJobType::Repair->value,
            'technicians' => $canPlan ? FieldJobController::technicians($customer) : [],
        ];
    }

    /**
     * The newest support tickets.
     *
     * @return list<array<string, mixed>>
     */
    private function tickets(Customer $customer): array
    {
        $timezone = $this->settings->now()->getTimezone()->getName();

        return array_values($customer->tickets()->with('lastMessage')->latest('last_message_at')->latest('id')->limit(5)->get()
            ->map(fn (Ticket $ticket) => [
                ...$ticket->summary($timezone),
                'kind' => $ticket->category->value,
                'message' => $ticket->preview(),
                'waited' => $ticket->status === TicketStatus::Open ? $ticket->waited() : null,
            ])->all());
    }

    /** Ends the customer's session or DHCP lease so their router connects again. */
    public function kick(Customer $customer, KickCustomer $kick): RedirectResponse
    {
        abort_unless($this->canBeKicked($customer), 422);

        try {
            $routers = $kick->handle($customer);
            $toast = $routers === []
                ? ['type' => 'info', 'message' => __(':name is not online at :pop.', ['name' => $customer->name, 'pop' => $customer->pop->name])]
                : ['type' => 'success', 'message' => __('The connection of :name was restarted on :routers. Their router connects again in a few seconds.', ['name' => $customer->name, 'routers' => implode(', ', $routers)])];
        } catch (RouterError $e) {
            $toast = ['type' => 'error', 'message' => $e->getMessage()];
        }

        Inertia::flash('toast', $toast);

        // Asked for on the list or on the customer's page: stay there.
        return back(fallback: route('admin.customers.show', $customer));
    }

    /**
     * What the customer types into their router for a static IP, or null.
     *
     * @return array<string, mixed>|null
     */
    private function staticIp(Customer $customer): ?array
    {
        $staticIp = $customer->staticIp;

        if (! $staticIp) {
            return null;
        }

        return [
            'id' => $staticIp->id,
            'ip' => $staticIp->ip,
            'netmask' => $staticIp->block->netmask(),
            'prefix' => $staticIp->block->prefix,
            'gateway' => $staticIp->block->gateway(),
            'dns' => $staticIp->block->router->dns_servers ? str_replace(',', ', ', $staticIp->block->router->dns_servers) : null,
            'price' => Money::short($staticIp->price, $this->settings->currency()),
            'since' => $staticIp->assigned_at?->timezone($this->calendar->today()->getTimezone())->format('j M Y'),
        ];
    }

    /**
     * Blocks on routers at the customer's POP, with the address they would get.
     *
     * @return list<array<string, mixed>>
     */
    private function ipBlocksFor(Customer $customer): array
    {
        return array_values(AssignStaticIpRequest::blocksFor($customer)->with('router:id,name')->orderBy('network')->get()
            ->map(fn (IpBlock $block) => [
                'value' => (string) $block->id,
                'label' => "{$block->cidr()} · {$block->router->name}",
                'price' => Money::toDecimal($block->price),
                'next_free' => $block->nextFree(),
            ])->all());
    }

    private function canBeKicked(Customer $customer): bool
    {
        // Nothing is connected before the installation or after the customer has left.
        return ! in_array($customer->status, [CustomerStatus::Pending, CustomerStatus::Closed], true) && match ($customer->connection_type) {
            ConnectionType::Pppoe => $customer->pppoe_username !== null,
            ConnectionType::Dhcp => $customer->mac_address !== null,
            ConnectionType::Static => false,
        };
    }

    /** Staff confirm the NID number matches the card images and the person. */
    public function verifyKyc(Request $request, Customer $customer): RedirectResponse
    {
        if (! $customer->nid || ! $customer->nid_front || ! $customer->nid_back) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Add the NID number and both sides of the card first.')]);

            return back();
        }

        $customer->forceFill(['kyc_verified_at' => now(), 'kyc_verified_by' => $this->actor($request)->id])->save();
        AuditLog::record(AuditAction::KycVerified, $customer);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('NID marked as checked.')]);

        return back();
    }

    private function form(Request $request, ?Customer $customer = null): Response
    {
        $actor = $this->actor($request);
        $pops = Pop::options($actor);
        // The page asks again with ?pop= when another POP is chosen: only its boxes are sent.
        $popId = $request->validate(['pop' => ['nullable', 'integer']])['pop'] ?? $customer->pop_id ?? (count($pops) === 1 ? $pops[0]['value'] : 0);
        $currency = $this->settings->currency();

        return Inertia::render('admin/customers/Edit', [
            'customer' => $customer ? [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'latitude' => $customer->latitude,
                'longitude' => $customer->longitude,
                'pop_id' => (string) $customer->pop_id,
                ...$customer->only(['fiber_box_id', 'fiber_port', 'drop_length']),
                'package_id' => (string) $customer->package_id,
                'status' => $customer->status->value,
                'connection_type' => $customer->connection_type->value,
                'pppoe_username' => $customer->pppoe_username,
                'mac_address' => $customer->mac_address,
                'nid' => $this->maskedNid($customer),
            ] : null,
            'documents' => $this->documents($customer),
            'pops' => $pops,
            'boxes' => in_array((string) $popId, array_column($pops, 'value'), true) ? FiberBox::options((int) $popId, $customer) : [],
            // Archived packages take no one new, but a customer keeps the one they have.
            'packages' => Package::query()
                ->where(fn ($query) => $query->where('status', '!=', PackageStatus::Archived)->orWhereKey($customer->package_id ?? 0))
                ->with('regions:id')
                ->orderBy('download_kbps')->orderBy('name')
                ->get()
                ->map(fn (Package $package) => [
                    'value' => (string) $package->id,
                    'label' => $package->name.', '.Money::short($package->price, $currency)
                        .($package->status === PackageStatus::Hidden ? ', '.__('staff only') : ''),
                    'price' => $package->price,
                    'regions' => $package->regions->pluck('id'),
                ]),
            'connectionTypes' => ConnectionType::options(),
            'canSetPaidUntil' => ! $customer && SaveCustomerRequest::maySetPaidUntil($actor),
            'statuses' => $customer
                ? CustomerStatus::options()
                : array_slice(CustomerStatus::options(), 0, 2),
        ]);
    }

    private function saved(Customer $customer, ?string $password, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        if ($password) {
            Inertia::flash('router_password', $password);
        }

        return to_route('admin.customers.show', $customer);
    }

    /**
     * @return array<string, mixed>
     */
    private function kyc(Customer $customer): array
    {
        return [
            'nid' => $this->maskedNid($customer),
            'documents' => $this->documents($customer),
            'verified_at' => $customer->kyc_verified_at?->timezone($this->calendar->today()->getTimezone())->format('j M Y'),
            'verified_by' => $customer->kycVerifier?->name,
        ];
    }

    /** How the customer signs in, for the list: username, MAC, or the type itself. */
    private function login(Customer $customer): string
    {
        return $customer->pppoe_username ?? $customer->mac_address ?? $customer->connection_type->label();
    }

    private function maskedNid(Customer $customer): ?string
    {
        return $customer->nid ? '•••• '.substr($customer->nid, -4) : null;
    }

    /**
     * Each KYC image with a private link, or none yet. The link changes when the
     * file does, so a replaced image never shows from the browser's memory.
     *
     * @return list<array{key: string, label: string, url: string|null}>
     */
    private function documents(?Customer $customer): array
    {
        return array_map(function (KycDocument $document) use ($customer) {
            $path = $customer?->getAttribute($document->value);

            return [
                'key' => $document->value,
                'label' => $document->label(),
                'url' => $customer && is_string($path)
                    ? route('admin.customers.documents.show', [$customer, $document, 'v' => substr(md5($path), 0, 8)], false)
                    : null,
            ];
        }, KycDocument::cases());
    }

    /**
     * @return array{value: string, label: string, tone: string}
     */
    private function status(CustomerStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label(), 'tone' => $status->tone()];
    }
}

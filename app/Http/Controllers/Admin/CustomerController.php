<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Customers\SaveCustomer;
use App\Actions\Customers\StoreKycDocument;
use App\Actions\Network\KickCustomer;
use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\KycDocument;
use App\Enums\PackageStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignStaticIpRequest;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\IpBlock;
use App\Models\Package;
use App\Models\Pop;
use App\Models\User;
use App\Network\RouterError;
use App\Support\BillingCalendar;
use App\Support\Money;
use App\Support\Settings;
use App\Support\UsageHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(private readonly Settings $settings, private readonly BillingCalendar $calendar, private readonly UsageHistory $usage) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(CustomerStatus::class)],
            'pop' => ['nullable', 'integer'],
        ]);

        $customers = Customer::visibleTo($actor)
            ->search($filters['search'] ?? null)
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['pop'] ?? null, fn ($query, int|string $pop) => $query->where('pop_id', $pop))
            ->with(['package:id,name', 'pop:id,name'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Customer $customer) => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'login' => $this->login($customer),
                'package' => $customer->package->name,
                'pop' => $customer->pop->name,
                'status' => $this->status($customer->status),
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
            'statuses' => CustomerStatus::options(),
            'pops' => Pop::options($actor),
            'canCreate' => $actor->can('create', Customer::class),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($this->actor($request));
    }

    public function store(SaveCustomerRequest $request, SaveCustomer $save): RedirectResponse
    {
        [$customer, $password] = $save->handle($request->values(), $request->documents(), $request->input('reason'), $this->actor($request));

        return $this->saved($customer, $password, __('Customer :name added.', ['name' => $customer->name]));
    }

    public function show(Request $request, Customer $customer): Response
    {
        $customer->load(['package', 'pop.region', 'reseller:id,name', 'kycVerifier:id,name', 'staticIp.block.router']);
        $canManageIps = Gate::allows('manage-network');

        return Inertia::render('admin/customers/Show', [
            'customer' => [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'status' => $this->status($customer->status),
                'connection_type' => $customer->connection_type->label(),
                'pppoe_username' => $customer->pppoe_username,
                'mac_address' => $customer->mac_address,
                'package' => [
                    'name' => $customer->package->name,
                    'speed' => round($customer->package->download_kbps / 1000, 1).'M / '.round($customer->package->upload_kbps / 1000, 1).'M',
                    'price' => Money::format($customer->package->price, $this->settings->currency()),
                ],
                'used_this_month' => $this->usage->thisMonth($customer),
                'fair_use' => $this->usage->fairUse($customer),
                'pop' => $customer->pop->name,
                'region' => $customer->pop->region->name,
                'reseller' => $customer->reseller?->name,
                'since' => $customer->created_at->toFormattedDateString(),
                'kyc' => $this->kyc($customer),
            ],
            'canEdit' => $this->actor($request)->can('update', $customer),
            'canKick' => Gate::allows('manage-suspend') && $this->canBeKicked($customer),
            'staticIp' => $this->staticIp($customer),
            'ipBlocks' => $canManageIps && ! $customer->staticIp ? $this->ipBlocksFor($customer) : [],
            'canManageIps' => $canManageIps,
            'currency' => $this->settings->currency()->symbol(),
            'restDays' => IpBlock::REST_DAYS,
            'billing' => Gate::allows('view-billing') ? $this->billing($customer) : null,
        ]);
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
            'paid_until' => $customer->expires_at?->toFormattedDateString(),
            'invoices' => $customer->invoices()->latest('id')->limit(6)->get()->map(fn (Invoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'period' => $this->calendar->describe($invoice->period_start, $invoice->period_end),
                'total' => Money::format($invoice->total, $invoice->currency),
                'status' => $invoice->state($today),
            ]),
        ];
    }

    public function edit(Request $request, Customer $customer): Response
    {
        return $this->form($this->actor($request), $customer);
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

    /** Ends the customer's session or DHCP lease so their router connects again. */
    public function kick(Customer $customer, KickCustomer $kick): RedirectResponse
    {
        abort_unless($this->canBeKicked($customer), 422);

        try {
            $routers = $kick->handle($customer);
            $toast = $routers === []
                ? ['type' => 'info', 'message' => __(':name is not online at :pop.', ['name' => $customer->name, 'pop' => $customer->pop->name])]
                : ['type' => 'success', 'message' => __(':name disconnected from :routers. Their router dials again in a few seconds.', ['name' => $customer->name, 'routers' => implode(', ', $routers)])];
        } catch (RouterError $e) {
            $toast = ['type' => 'error', 'message' => $e->getMessage()];
        }

        Inertia::flash('toast', $toast);

        return to_route('admin.customers.show', $customer);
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
            'price' => Money::format($staticIp->price, $this->settings->currency()),
            'since' => $staticIp->assigned_at?->toFormattedDateString(),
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
        return match ($customer->connection_type) {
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

    private function form(User $actor, ?Customer $customer = null): Response
    {
        $currency = $this->settings->currency();

        return Inertia::render('admin/customers/Edit', [
            'customer' => $customer ? [
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'pop_id' => (string) $customer->pop_id,
                'package_id' => (string) $customer->package_id,
                'status' => $customer->status->value,
                'connection_type' => $customer->connection_type->value,
                'pppoe_username' => $customer->pppoe_username,
                'mac_address' => $customer->mac_address,
                'nid' => $this->maskedNid($customer),
            ] : null,
            'documents' => $this->documents($customer),
            'pops' => Pop::options($actor),
            // Archived packages take no one new, but a customer keeps the one they have.
            'packages' => Package::query()
                ->where(fn ($query) => $query->where('status', '!=', PackageStatus::Archived)->orWhereKey($customer->package_id ?? 0))
                ->with('regions:id')
                ->orderBy('download_kbps')->orderBy('name')
                ->get()
                ->map(fn (Package $package) => [
                    'value' => (string) $package->id,
                    'label' => $package->name.' · '.Money::format($package->price, $currency)
                        .($package->status === PackageStatus::Hidden ? ' · '.__('staff only') : ''),
                    'price' => $package->price,
                    'regions' => $package->regions->pluck('id'),
                ]),
            'connectionTypes' => ConnectionType::options(),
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
            'verified_at' => $customer->kyc_verified_at?->toFormattedDateString(),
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

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}

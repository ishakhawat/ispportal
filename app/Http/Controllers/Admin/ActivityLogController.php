<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccessLevel;
use App\Enums\AfterLimit;
use App\Enums\Area;
use App\Enums\AuditAction;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\ConnectionType;
use App\Enums\Currency;
use App\Enums\CustomerStatus;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Enums\RouterApi;
use App\Enums\RouterConnection;
use App\Enums\Scope;
use App\Enums\UpstreamType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\IpBlock;
use App\Models\Region;
use App\Models\Role;
use App\Models\Router;
use App\Models\UpstreamLink;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    /** @var array<int, string> */
    private array $roleNames = [];

    /** @var array<int, string> */
    private array $regionNames = [];

    private Currency $currency = Currency::Bdt;

    /** Stored in paisa; shown as money. */
    private const MONEY_KEYS = ['price', 'reseller_price', 'late_fee', 'reconnection_fee', 'amount'];

    /**
     * Stored as enum values; shown as their labels.
     *
     * @var array<string, class-string<Scope|PackageStatus|PackageType|BoostSpeed|BoostNights|AfterLimit>>
     */
    private const ENUM_KEYS = [
        'scope' => Scope::class,
        'status' => PackageStatus::class,
        'type' => PackageType::class,
        'night_speed' => BoostSpeed::class,
        'night_days' => BoostNights::class,
        'after_limit' => AfterLimit::class,
    ];

    /** Keys whose enum depends on what changed: a customer's status is not a package's. */
    private const SUBJECT_ENUM_KEYS = [
        Customer::class => ['status' => CustomerStatus::class, 'connection_type' => ConnectionType::class],
        Router::class => ['api' => RouterApi::class, 'connection' => RouterConnection::class],
        UpstreamLink::class => ['type' => UpstreamType::class],
    ];

    public function index(Request $request, Settings $settings): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');

        $filters = $request->validate([
            'action' => ['nullable', Rule::enum(AuditAction::class)],
            'user' => ['nullable', 'integer'],
        ]);

        // Regional viewers only see what staff in their region did.
        $visibleStaff = User::visibleTo($actor)->select('id');

        $logs = AuditLog::query()
            ->with(['user:id,name', 'subject'])
            ->when($actor->role?->scope !== Scope::All, fn ($query) => $query->whereIn('user_id', $visibleStaff))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['user'] ?? null, fn ($query, $user) => $query->where('user_id', $user))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $this->roleNames = Role::pluck('name', 'id')->all();
        $this->regionNames = Region::pluck('name', 'id')->all();
        $this->currency = $settings->currency();
        $timezone = $settings->now()->getTimezone();

        return Inertia::render('admin/activity/Index', [
            'logs' => $logs->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at->timezone($timezone)->format('j M Y, g:i A'),
                'by' => $log->user->name ?? __('System or customer'),
                'action' => $log->action->label(),
                'subject' => $this->subjectName($log),
                'changes' => $this->changes($log),
                'ip' => $log->ip,
            ]),
            'filters' => ['action' => $filters['action'] ?? null, 'user' => $filters['user'] ?? null],
            'actions' => AuditAction::options(),
            'staff' => User::visibleTo($actor)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user) => ['value' => (string) $user->id, 'label' => $user->name]),
        ]);
    }

    private function subjectName(AuditLog $log): string
    {
        $subject = $log->subject;

        // A deleted role is gone, but its name is kept in the log entry.
        if ($subject instanceof IpBlock) {
            return $subject->cidr();
        }

        return $subject->name ?? $subject->code ?? $log->before['name'] ?? $log->before['code'] ?? '#'.$log->getAttribute('subject_id');
    }

    /**
     * What changed, in words: [{field, from, to}], one row per changed value.
     *
     * @return list<array{field: string, from: string|null, to: string|null}>
     */
    private function changes(AuditLog $log): array
    {
        $before = $log->before ?? [];
        $after = $log->after ?? [];
        $rows = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if ($key === 'permissions') {
                array_push($rows, ...$this->permissionChanges($before['permissions'] ?? [], $after['permissions'] ?? []));

                continue;
            }

            $from = $this->describe($key, $before[$key] ?? null, $log->subject_type);
            $to = $this->describe($key, $after[$key] ?? null, $log->subject_type);

            if ($from !== $to) {
                $rows[] = ['field' => $this->fieldLabel($key), 'from' => $from, 'to' => $to];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @return list<array{field: string, from: string|null, to: string|null}>
     */
    private function permissionChanges(array $before, array $after): array
    {
        $rows = [];

        foreach (Area::cases() as $area) {
            $from = AccessLevel::tryFrom($before[$area->value] ?? 'none') ?? AccessLevel::None;
            $to = AccessLevel::tryFrom($after[$area->value] ?? 'none') ?? AccessLevel::None;

            if ($from !== $to) {
                $rows[] = ['field' => $area->label(), 'from' => $from->label(), 'to' => $to->label()];
            }
        }

        return $rows;
    }

    private function describe(string $key, mixed $value, string $subjectType): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        if (str_ends_with($key, '_kbps')) {
            return round((int) $value / 1000, 1).' Mbps';
        }

        if (in_array($key, self::MONEY_KEYS, true)) {
            return Money::format((int) $value, $this->currency);
        }

        $enum = self::SUBJECT_ENUM_KEYS[$subjectType][$key] ?? self::ENUM_KEYS[$key] ?? null;

        if ($enum) {
            return $enum::tryFrom((string) $value)?->label() ?? (string) $value;
        }

        return match ($key) {
            'role_id' => $this->roleNames[(int) $value] ?? __('Removed role'),
            'region_id' => $this->regionNames[(int) $value] ?? __('Removed region'),
            'is_active' => $value ? __('Can sign in') : __('Turned off'),
            default => is_bool($value) ? ($value ? __('Yes') : __('No')) : (string) $value,
        };
    }

    private function fieldLabel(string $key): string
    {
        return match ($key) {
            'role_id' => __('Role'),
            'region_id' => __('Region'),
            'is_active' => __('Status'),
            'scope' => __('Which records'),
            'pop' => __('POP'),
            'pops' => __('POPs'),
            'drop_length' => __('Cable to the home (m)'),
            'customers' => __('Customers'),
            'due_on' => __('Date'),
            'nid' => __('NID number'),
            'pppoe_username' => __('Router username'),
            'mac_address' => __('MAC address'),
            'kyc_documents' => __('NID and photo images'),
            'host' => __('Address'),
            'verify_tls' => __('Trusted certificate'),
            'api' => __('RouterOS'),
            'dns_servers' => __('DNS servers'),
            'cidr' => __('Block'),
            'radius_address' => __('FreeRADIUS address'),
            'wireguard_address' => __('WireGuard address'),
            'wireguard_port' => __('WireGuard port'),
            'wireguard_public_key' => __('WireGuard public key'),
            'static_ip' => __('Static IP'),
            'paid_until' => __('Paid until'),
            // download_kbps reads as Download, logo_path as Logo path.
            default => ucfirst(str_replace(['_kbps', '_'], ['', ' '], $key)),
        };
    }
}

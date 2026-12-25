<?php

namespace App\Models;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\Scope;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A subscriber. Their router login lives here too: one connection, one login
 * (a PPPoE username and password, or the router's MAC address for DHCP).
 * They sign in to the customer portal with the "customer" guard.
 *
 * @property int $id
 * @property string|null $code
 * @property string $name
 * @property string $phone
 * @property string|null $email lower case; for signing in to My account
 * @property string|null $password for My account (hashed), optional: a code always works
 * @property string $address
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int $region_id
 * @property int $pop_id
 * @property int|null $fiber_box_id
 * @property int|null $fiber_port
 * @property int|null $drop_length metres of cable from the box to the home
 * @property int $package_id
 * @property int|null $reseller_id
 * @property CustomerStatus $status
 * @property CarbonImmutable|null $expires_at paid time runs out at the start of this day
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable|null $closed_at
 * @property bool $suspended_unpaid suspended by the billing job, so a payment restores them
 * @property bool $over_fair_use used up this month's fair use, so on the slower speed
 * @property ConnectionType $connection_type
 * @property string|null $pppoe_username
 * @property string|null $pppoe_password
 * @property string|null $mac_address
 * @property string|null $nid
 * @property string|null $nid_front
 * @property string|null $nid_back
 * @property string|null $photo
 * @property Carbon|null $kyc_verified_at
 * @property int|null $kyc_verified_by
 * @property Carbon $created_at
 * @property-read Region $region
 * @property-read Pop $pop
 * @property-read FiberBox|null $fiberBox
 * @property-read Package $package
 * @property-read User|null $reseller
 * @property-read User|null $kycVerifier
 */
#[Fillable(['name', 'phone', 'email', 'address', 'latitude', 'longitude', 'pop_id', 'fiber_box_id', 'fiber_port', 'drop_length', 'package_id', 'status', 'connection_type', 'pppoe_username', 'pppoe_password', 'mac_address', 'nid', 'expires_at'])]
#[Hidden(['password', 'pppoe_password', 'nid'])]
class Customer extends Model implements AuthenticatableContract
{
    /** How many days ahead paid time "ends soon". */
    public const ENDING_DAYS = 3;

    use Authenticatable;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $attributes = [
        'over_fair_use' => false,
    ];

    /** No "remember me" on the portal. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    protected static function booted(): void
    {
        // When the suspension started, however it happened: a static IP is kept 30 days from here.
        static::saving(function (Customer $customer) {
            if ($customer->isDirty('status')) {
                $suspended = $customer->status === CustomerStatus::Suspended;
                $customer->suspended_at = $suspended ? now() : null;
                $customer->closed_at = $customer->status === CustomerStatus::Closed ? now() : null;
                $customer->suspended_unpaid = $suspended && $customer->suspended_unpaid;
            }

            // Leaving, or moving to another POP, frees the port for the next customer.
            if (($customer->status === CustomerStatus::Closed && $customer->isDirty(['status', 'fiber_box_id']))
                || ($customer->exists && $customer->isDirty('pop_id') && ! $customer->isDirty('fiber_box_id'))) {
                $customer->fiber_box_id = null;
            }

            if ($customer->fiber_box_id === null && $customer->isDirty(['fiber_box_id', 'drop_length'])) {
                $customer->fiber_port = null;
                $customer->drop_length = null;
            }

            // A new number may be a new person: the password of the old one must not open the account.
            if ($customer->exists && self::localPhone($customer->phone) !== self::localPhone((string) $customer->getOriginal('phone'))) {
                $customer->password = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => CustomerStatus::class,
            'connection_type' => ConnectionType::class,
            'password' => 'hashed',
            'pppoe_password' => 'encrypted',
            'nid' => 'encrypted',
            'kyc_verified_at' => 'datetime',
            'expires_at' => 'date',
            'suspended_at' => 'datetime',
            'closed_at' => 'datetime',
            'suspended_unpaid' => 'boolean',
            'over_fair_use' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<Pop, $this> */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    /** @return BelongsTo<FiberBox, $this> */
    public function fiberBox(): BelongsTo
    {
        return $this->belongsTo(FiberBox::class);
    }

    /**
     * Where their cable goes, for the activity log.
     *
     * @return array<string, mixed>
     */
    public function fiberSnapshot(): array
    {
        return ['fiber_box' => $this->fiberBox?->code, 'fiber_port' => $this->fiber_port, 'drop_length' => $this->drop_length];
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<FieldJob, $this> */
    public function fieldJobs(): HasMany
    {
        return $this->hasMany(FieldJob::class);
    }

    /** @return HasOne<StaticIp, $this> */
    public function staticIp(): HasOne
    {
        return $this->hasOne(StaticIp::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function kycVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kyc_verified_by');
    }

    /**
     * A Bangladesh mobile however it was typed (+880…, 880…, or without the 0 that
     * spreadsheets drop) as 01XXXXXXXXX; any other number unchanged.
     */
    public static function localPhone(string $digits): string
    {
        return (string) preg_replace('/^(?:\+?88)?0?(1[3-9]\d{8})$/', '0$1', $digits);
    }

    /**
     * Every connection on a phone, matched on the last 10 digits: with or without +88.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeOnPhone(Builder $query, string $phone): void
    {
        $query->where('phone', 'like', '%'.substr($phone, -10));
    }

    /**
     * Every connection of the person who signs in as this email or mobile number.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeSignsInAs(Builder $query, string $login): void
    {
        str_contains($login, '@') ? $query->where('email', $login) : $query->onPhone($login);
    }

    /**
     * Customers a staff member may see: everyone for all-region roles, their
     * region's for regional roles, and only the ones they sold for resellers.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        match ($viewer->role?->scope) {
            Scope::All => null,
            Scope::Region => $query->where('region_id', $viewer->region_id ?? 0),
            default => $query->where('reseller_id', $viewer->id),
        };
    }

    /**
     * Those the portal can see online or offline: a static IP never reports.
     *
     * @param  Builder<self>  $query
     */
    public function scopeReportsOnline(Builder $query): void
    {
        $query->where('status', CustomerStatus::Active)->where('connection_type', '!=', ConnectionType::Static);
    }

    /**
     * Active customers whose paid time ends today or in the next few days.
     *
     * @param  Builder<self>  $query
     */
    public function scopeEndingSoon(Builder $query, CarbonImmutable $today): void
    {
        $query->where('status', CustomerStatus::Active)
            ->whereDate('expires_at', '>=', $today->toDateString())
            ->whereDate('expires_at', '<=', $today->addDays(self::ENDING_DAYS)->toDateString());
    }

    /** The same rule as scopeVisibleTo, for one customer that is already loaded. */
    public function isVisibleTo(User $viewer): bool
    {
        return match ($viewer->role?->scope) {
            Scope::All => true,
            Scope::Region => $this->region_id === $viewer->region_id,
            default => $this->reseller_id === $viewer->id,
        };
    }

    /**
     * Name, phone, customer code, PPPoE username or MAC address containing the text.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, ?string $text): void
    {
        $text = trim((string) $text);

        if ($text === '') {
            return;
        }

        // Phones are stored as digits only, so "01711-000 000" still matches.
        $digits = (string) preg_replace('/\D/', '', $text);

        $query->where(fn (Builder $query) => $query
            ->where('name', 'like', "%{$text}%")
            ->orWhere('code', 'like', "%{$text}%")
            ->orWhere('email', 'like', "%{$text}%")
            ->orWhere('pppoe_username', 'like', "%{$text}%")
            ->orWhere('mac_address', 'like', '%'.strtoupper($text).'%')
            ->when(strlen($digits) >= 3, fn (Builder $query) => $query->orWhere('phone', 'like', "%{$digits}%")));
    }
}

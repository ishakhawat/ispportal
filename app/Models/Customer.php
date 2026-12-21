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
 * @property string $address
 * @property int $region_id
 * @property int $pop_id
 * @property int $package_id
 * @property int|null $reseller_id
 * @property CustomerStatus $status
 * @property CarbonImmutable|null $expires_at paid time runs out at the start of this day
 * @property CarbonImmutable|null $suspended_at
 * @property bool $suspended_unpaid suspended by the billing job, so a payment restores them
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
 * @property-read Package $package
 * @property-read User|null $reseller
 * @property-read User|null $kycVerifier
 */
#[Fillable(['name', 'phone', 'address', 'pop_id', 'package_id', 'status', 'connection_type', 'pppoe_username', 'pppoe_password', 'mac_address', 'nid', 'expires_at'])]
#[Hidden(['pppoe_password', 'nid'])]
class Customer extends Model implements AuthenticatableContract
{
    use Authenticatable;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /** Portal sign-in is by SMS code each time: no password and no "remember me". */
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
                $customer->suspended_unpaid = $suspended && $customer->suspended_unpaid;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => CustomerStatus::class,
            'connection_type' => ConnectionType::class,
            'pppoe_password' => 'encrypted',
            'nid' => 'encrypted',
            'kyc_verified_at' => 'datetime',
            'expires_at' => 'date',
            'suspended_at' => 'datetime',
            'suspended_unpaid' => 'boolean',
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
            ->orWhere('pppoe_username', 'like', "%{$text}%")
            ->orWhere('mac_address', 'like', '%'.strtoupper($text).'%')
            ->when(strlen($digits) >= 3, fn (Builder $query) => $query->orWhere('phone', 'like', "%{$digits}%")));
    }
}

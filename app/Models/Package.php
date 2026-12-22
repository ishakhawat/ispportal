<?php

namespace App\Models;

use App\Enums\AfterLimit;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use Carbon\CarbonInterface;
use Database\Factories\PackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bandwidth package. Speeds are kbps, money is paisa. Packages are archived,
 * never deleted, so invoices and customers always point at a real package.
 *
 * @property int $id
 * @property string $name
 * @property PackageType $type
 * @property PackageStatus $status
 * @property int $download_kbps
 * @property int $upload_kbps
 * @property int|null $burst_kbps
 * @property int|null $burst_seconds
 * @property bool $night_boost
 * @property string|null $night_start
 * @property string|null $night_end
 * @property BoostSpeed|null $night_speed
 * @property BoostNights|null $night_days
 * @property int $price
 * @property int|null $reseller_price
 * @property int|null $fair_use_gb
 * @property AfterLimit|null $after_limit
 * @property bool $self_upgrade
 */
#[Fillable([
    'name', 'type', 'status', 'download_kbps', 'upload_kbps', 'burst_kbps', 'burst_seconds',
    'night_boost', 'night_start', 'night_end', 'night_speed', 'night_days',
    'price', 'reseller_price', 'fair_use_gb', 'after_limit', 'self_upgrade',
])]
class Package extends Model
{
    /** @use HasFactory<PackageFactory> */
    use HasFactory;

    /** Bytes in the GB of a fair-use limit. */
    public const GB = 1_000_000_000;

    protected function casts(): array
    {
        return [
            'type' => PackageType::class,
            'status' => PackageStatus::class,
            'download_kbps' => 'integer',
            'upload_kbps' => 'integer',
            'burst_kbps' => 'integer',
            'burst_seconds' => 'integer',
            'night_boost' => 'boolean',
            'night_speed' => BoostSpeed::class,
            'night_days' => BoostNights::class,
            'price' => 'integer',
            'reseller_price' => 'integer',
            'fair_use_gb' => 'integer',
            'after_limit' => AfterLimit::class,
            'self_upgrade' => 'boolean',
        ];
    }

    /**
     * Regions the package is offered in; none means every region.
     *
     * @return BelongsToMany<Region, $this>
     */
    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class);
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** Whether staff may put a customer in this region on it (archived packages take no one new). */
    public function isOfferedIn(int $regionId): bool
    {
        return $this->status !== PackageStatus::Archived
            && (! $this->regions()->exists() || $this->regions()->whereKey($regionId)->exists());
    }

    /**
     * Whether night boost is on at $at, which must already be in the company's time zone.
     * A window that ends before it starts (22:00–06:00) runs past midnight.
     */
    public function isBoostedAt(CarbonInterface $at): bool
    {
        if (! $this->night_boost || ! $this->night_start || ! $this->night_end || ! $this->night_days) {
            return false;
        }

        $time = $at->format('H:i');
        $start = substr($this->night_start, 0, 5);
        $end = substr($this->night_end, 0, 5);

        $inWindow = $start < $end
            ? $time >= $start && $time < $end
            : $time >= $start || $time < $end;

        // The night belongs to the evening it started on: 01:00 Friday is Thursday night.
        return $inWindow && $this->night_days->includes($at->copy()->subHours(12));
    }

    /**
     * Packages a customer may move to themselves: dearer, of the same kind,
     * offered in their region and open to self-upgrade. Anything else is staff's.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUpgradesFor(Builder $query, Customer $customer): void
    {
        $query->where('status', PackageStatus::Active)
            ->where('self_upgrade', true)
            ->where('type', $customer->package->type)
            ->where('price', '>', $customer->package->price)
            ->where(fn (Builder $query) => $query->whereDoesntHave('regions')
                ->orWhereHas('regions', fn (Builder $query) => $query->whereKey($customer->region_id)));
    }

    /** A speed of this package once the customer has used up the fair use. */
    public function speedOverFairUse(int $kbps): int
    {
        return intdiv($kbps * ($this->after_limit?->percent() ?? 100), 100);
    }

    /** 20000 kbps as "20M", 1500 as "1.5M". */
    public static function mbps(int $kbps): string
    {
        return $kbps % 1000 === 0 ? intdiv($kbps, 1000).'M' : round($kbps / 1000, 1).'M';
    }
}

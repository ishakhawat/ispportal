<?php

namespace App\Models;

use Database\Factories\IpBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A public IPv4 block routed to one router. The first address after the network
 * is the gateway; customers get the addresses between it and the broadcast.
 *
 * @property int $id
 * @property int $router_id
 * @property string $network
 * @property int $prefix
 * @property string|null $upstream
 * @property int $price paisa a month
 * @property Carbon $created_at
 * @property-read Router $router
 */
#[Fillable(['router_id', 'network', 'prefix', 'upstream', 'price'])]
class IpBlock extends Model
{
    /** @use HasFactory<IpBlockFactory> */
    use HasFactory;

    /** Released addresses rest this long, so traffic for the old customer never reaches a new one. */
    public const REST_DAYS = 7;

    /** A suspended customer keeps their static IP this long, then it is released. */
    public const KEEP_SUSPENDED_DAYS = 30;

    protected function casts(): array
    {
        return ['prefix' => 'integer', 'price' => 'integer'];
    }

    /** @return BelongsTo<Router, $this> */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /** @return HasMany<StaticIp, $this> */
    public function staticIps(): HasMany
    {
        return $this->hasMany(StaticIp::class);
    }

    /**
     * Blocks on routers the viewer may see.
     *
     * @param  Builder<IpBlock>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('router_id', Router::visibleTo($viewer)->select('id'));
    }

    public function cidr(): string
    {
        return "{$this->network}/{$this->prefix}";
    }

    public function gateway(): string
    {
        return (string) long2ip($this->first() + 1);
    }

    public function netmask(): string
    {
        return (string) long2ip(-1 << (32 - $this->prefix) & 0xFFFFFFFF);
    }

    /** Addresses customers can get: not the network, gateway or broadcast. */
    public function usable(): int
    {
        return max(0, 2 ** (32 - $this->prefix) - 3);
    }

    /** Whether a customer may get this address from the block. */
    public function canHold(string $ip): bool
    {
        $n = ip2long($ip);

        return $n !== false && $n > $this->first() + 1 && $n < $this->last();
    }

    /**
     * Addresses customers can get, lowest first.
     *
     * @return list<string>
     */
    public function hosts(): array
    {
        return array_map(fn (int $n) => (string) long2ip($n), range($this->first() + 2, $this->last() - 1));
    }

    /**
     * Addresses that are assigned or still resting after a release.
     *
     * @return list<string>
     */
    public function takenIps(): array
    {
        return array_values(array_map(strval(...), $this->staticIps()->taken()->pluck('ip')->all()));
    }

    /**
     * The lowest address nobody has or had in the last REST_DAYS, or null when the block is full.
     *
     * @param  array<int, string>|null  $taken  the taken addresses when already loaded
     */
    public function nextFree(?array $taken = null): ?string
    {
        return array_values(array_diff($this->hosts(), $taken ?? $this->takenIps()))[0] ?? null;
    }

    private function first(): int
    {
        return (int) ip2long($this->network);
    }

    private function last(): int
    {
        return $this->first() + 2 ** (32 - $this->prefix) - 1;
    }
}

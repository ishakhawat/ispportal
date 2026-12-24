<?php

namespace App\Models;

use App\Enums\UpstreamStatus;
use App\Enums\UpstreamType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One IIG, BDIX or cache link and the router port it lands on.
 *
 * @property int $id
 * @property int $router_id
 * @property string $name
 * @property UpstreamType $type
 * @property string|null $provider
 * @property string $interface
 * @property int $capacity_mbps
 * @property int $price paisa per Mbps a month
 * @property CarbonImmutable|null $contract_ends_at
 * @property bool $in_use
 * @property UpstreamStatus $status
 * @property int|null $download_bps
 * @property int|null $upload_bps
 * @property int|null $rx_bytes the port's counters at checked_at
 * @property int|null $tx_bytes
 * @property CarbonImmutable|null $checked_at
 * @property-read Router $router
 */
class UpstreamLink extends Model
{
    /** Contracts ending within this many days are pointed out. */
    public const RENEW_DAYS = 30;

    protected $fillable = ['router_id', 'name', 'type', 'provider', 'interface', 'capacity_mbps', 'price', 'contract_ends_at', 'in_use'];

    protected $attributes = ['status' => UpstreamStatus::Unknown->value];

    protected function casts(): array
    {
        return [
            'type' => UpstreamType::class,
            'capacity_mbps' => 'integer',
            'price' => 'integer',
            'contract_ends_at' => 'date',
            'in_use' => 'boolean',
            'status' => UpstreamStatus::class,
            'download_bps' => 'integer',
            'upload_bps' => 'integer',
            'rx_bytes' => 'integer',
            'tx_bytes' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Router, $this> */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /** In use, but the port is down or gone. */
    public function isDown(): bool
    {
        return $this->in_use && in_array($this->status, [UpstreamStatus::Down, UpstreamStatus::Missing], true);
    }

    public function monthlyCost(): int
    {
        return $this->capacity_mbps * $this->price;
    }

    /**
     * Links on the routers the viewer may see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('router_id', Router::visibleTo($viewer)->select('id'));
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A public address from an IP block. With a customer it is assigned; without one
 * it was released at released_at and rests for IpBlock::REST_DAYS.
 *
 * @property int $id
 * @property int $ip_block_id
 * @property string $ip
 * @property int|null $customer_id
 * @property int $price paisa a month
 * @property Carbon|null $assigned_at
 * @property Carbon|null $released_at
 * @property-read IpBlock $block
 * @property-read Customer|null $customer
 */
class StaticIp extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'integer', 'assigned_at' => 'datetime', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<IpBlock, $this> */
    public function block(): BelongsTo
    {
        return $this->belongsTo(IpBlock::class, 'ip_block_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Assigned, or released less than REST_DAYS ago.
     *
     * @param  Builder<StaticIp>  $query
     */
    public function scopeTaken(Builder $query): void
    {
        $query->where(fn (Builder $taken) => $taken
            ->whereNotNull('customer_id')
            ->orWhere('released_at', '>', now()->subDays(IpBlock::REST_DAYS)));
    }
}

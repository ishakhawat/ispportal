<?php

namespace App\Models;

use Database\Factories\FiberBoxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where a POP's main cable is split into one cable for each home. Every box is fed
 * straight from its POP.
 *
 * @property int $id
 * @property int $pop_id
 * @property string $code
 * @property int $ports
 * @property string|null $place
 * @property float|null $latitude
 * @property float|null $longitude
 * @property-read Pop $pop
 */
#[Fillable(['pop_id', 'code', 'ports', 'place', 'latitude', 'longitude'])]
class FiberBox extends Model
{
    /** @use HasFactory<FiberBoxFactory> */
    use HasFactory;

    public const SIZES = [8, 16, 32];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    /** @return BelongsTo<Pop, $this> */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('pop_id', Pop::visibleTo($viewer)->select('id'));
    }

    /**
     * A POP's boxes with a free port, for a select box. The customer's own port counts as free.
     *
     * @return list<array<string, mixed>>
     */
    public static function options(int $popId, ?Customer $customer = null): array
    {
        return array_values(self::query()->where('pop_id', $popId)->with('customers:id,fiber_box_id,fiber_port')->get()
            ->sortBy('code', SORT_NATURAL)
            ->map(fn (self $box) => [
                'value' => (string) $box->id,
                'label' => $box->code,
                ...$box->only(['latitude', 'longitude']),
                'free' => array_values(array_diff(range(1, $box->ports), $box->customers->where('id', '!=', $customer?->id)->pluck('fiber_port')->all())),
            ])
            ->where('free', '!=', [])->all());
    }
}

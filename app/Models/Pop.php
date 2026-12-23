<?php

namespace App\Models;

use App\Enums\Scope;
use Database\Factories\PopFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A point of presence: the place in a region where customers' lines meet the network.
 *
 * @property int $id
 * @property int $region_id
 * @property string $name
 * @property string $code
 * @property float|null $latitude
 * @property float|null $longitude
 * @property-read Region $region
 */
#[Fillable(['region_id', 'name', 'code', 'latitude', 'longitude'])]
class Pop extends Model
{
    /** @use HasFactory<PopFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float'];
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @return HasMany<Router, $this> */
    public function routers(): HasMany
    {
        return $this->hasMany(Router::class);
    }

    /**
     * POPs a staff member may see and put customers on: all of them for all-region
     * roles, otherwise only their own region's.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->role?->scope !== Scope::All) {
            $query->where('region_id', $viewer->region_id ?? 0);
        }
    }

    /**
     * Choices for a POP select: "Mirpur · Dhaka", with the region for filtering.
     *
     * @return list<array{value: string, label: string, region: int}>
     */
    public static function options(User $viewer): array
    {
        return array_values(self::visibleTo($viewer)->with('region:id,name')->orderBy('name')->get()
            ->map(fn (self $pop) => ['value' => (string) $pop->id, 'label' => $pop->name.' · '.$pop->region->name, 'region' => $pop->region_id])
            ->all());
    }
}

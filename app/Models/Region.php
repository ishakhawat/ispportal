<?php

namespace App\Models;

use App\Enums\Scope;
use Database\Factories\RegionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 */
#[Fillable(['name', 'code'])]
class Region extends Model
{
    /** @use HasFactory<RegionFactory> */
    use HasFactory;

    /**
     * Regions a staff member works in: all of them for all-region roles,
     * otherwise only their own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->role?->scope !== Scope::All) {
            $query->whereKey($viewer->region_id ?? 0);
        }
    }
}

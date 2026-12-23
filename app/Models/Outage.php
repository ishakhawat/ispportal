<?php

namespace App\Models;

use App\Enums\RouterStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Many customers of one POP who went offline together (App\Actions\Network\DetectOutages).
 *
 * @property int $id
 * @property int $pop_id
 * @property int $online_before
 * @property int $dropped
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property-read Pop $pop
 */
class Outage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Pop, $this> */
    public function pop(): BelongsTo
    {
        return $this->belongsTo(Pop::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('pop_id', Pop::visibleTo($viewer)->select('id'));
    }

    /**
     * Where to look first. Only the optical equipment (OLT) can tell a cut fiber from a
     * power cut; the portal knows whether the router still answers.
     */
    public function hint(): string
    {
        $routers = $this->pop->routers;

        return match (true) {
            $routers->isEmpty() => __('No router is added at this POP, so check it first.'),
            $routers->every(fn (Router $router) => $router->status === RouterStatus::Unreachable) => __('The router does not answer either: check the power and the link at the POP.'),
            default => __('The router still answers: check the fiber and the power in the customers\' area.'),
        };
    }
}

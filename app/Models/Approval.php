<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\ApprovalAction;
use App\Enums\ApprovalStatus;
use App\Enums\AuditAction;
use App\Enums\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * One staff member's request to do something that needs a second person's yes.
 *
 * @property int $id
 * @property ApprovalAction $action
 * @property array<string, mixed> $before
 * @property array<string, mixed> $after
 * @property ApprovalStatus $status
 * @property int $requested_by
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property-read Package|Checkout|User $subject the staff member who asks, for a bulk suspend
 * @property-read User $requester
 * @property-read User|null $decider
 */
class Approval extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
            'before' => 'array',
            'after' => 'array',
            'status' => ApprovalStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The newest request of this kind about a package or an online payment. */
    public static function latestFor(Package|Checkout $subject, ApprovalAction $action): ?self
    {
        return self::query()->whereMorphedTo('subject', $subject)->where('action', $action)->with('requester:id,name')->latest('id')->first();
    }

    /**
     * Requests about what the viewer manages: refunds only of customers they may see,
     * and changes to many customers, which can cross regions, only for all-region roles or their own.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query
            ->whereIn('action', array_filter(ApprovalAction::cases(), fn (ApprovalAction $action) => $viewer->canAccess($action->area(), AccessLevel::Manage)))
            ->where(fn (Builder $query) => $query
                ->where('action', ApprovalAction::PriceChange)
                ->orWhere(fn (Builder $query) => $query
                    ->where('action', ApprovalAction::Refund)
                    ->whereIn('subject_id', Checkout::visibleTo($viewer)->select('id')))
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotIn('action', [ApprovalAction::PriceChange, ApprovalAction::Refund])
                    ->when($viewer->role?->scope !== Scope::All, fn (Builder $query) => $query->where('requested_by', $viewer->id))));
    }

    /** Writes a step of this request to the activity log, on the package, the refunded customer or who asked. */
    public function log(AuditAction $action, User $by): void
    {
        AuditLog::record(
            $action,
            $this->subject instanceof Checkout ? $this->subject->customer : $this->subject,
            $this->before,
            [...Arr::except($this->after, ['ids', 'from_id', 'to_id']), 'request' => $this->action->label(), 'asked_by' => $this->requester->name],
            $by,
        );
    }
}

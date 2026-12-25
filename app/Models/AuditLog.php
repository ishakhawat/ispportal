<?php

namespace App\Models;

use App\Enums\AuditAction;
use App\Support\StaffVisit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Who changed what, and how it looked before and after. Never edited or deleted.
 *
 * @property int $id
 * @property int|null $user_id
 * @property AuditAction $action
 * @property Carbon $created_at
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $ip
 */
#[Fillable(['user_id', 'action', 'subject_type', 'subject_id', 'before', 'after', 'ip'])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'before' => 'array',
            'after' => 'array',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  User|null  $by  who did it; defaults to the signed-in staff member; on customer portal requests
     *                         (their routes switch the default guard) to staff visiting it, else nobody
     */
    public static function record(AuditAction $action, Model $subject, ?array $before = null, ?array $after = null, ?User $by = null): self
    {
        return self::create([
            'user_id' => $by->id ?? (Auth::getDefaultDriver() === 'web' ? Auth::guard('web')->id() : StaffVisit::staff()?->id),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => request()->ip(),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}

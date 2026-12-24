<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\AuditAction;
use App\Enums\Scope;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $role_id
 * @property int|null $region_id
 * @property bool $is_active
 * @property-read Role|null $role
 * @property-read Region|null $region
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property-read Carbon|null $last_sign_in_at only after withLastSignIn()
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** Matches the column default, so a new model is active before it is reloaded. */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function canAccess(Area $area, AccessLevel $level = AccessLevel::View): bool
    {
        return $this->is_active
            && $this->role !== null
            && $this->role->level($area)->includes($level);
    }

    /**
     * Adds last_sign_in_at from the activity log; null for someone who never signed in.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithLastSignIn(Builder $query): void
    {
        $query->select('users.*')->selectSub(
            AuditLog::query()->selectRaw('max(created_at)')->whereColumn('user_id', 'users.id')->where('action', AuditAction::SignedIn),
            'last_sign_in_at',
        )->withCasts(['last_sign_in_at' => 'datetime']);
    }

    public function isOwner(): bool
    {
        return $this->role->is_owner ?? false;
    }

    /**
     * Staff a viewer may see: everyone for all-region roles, their region's staff
     * for regional roles, and only themselves otherwise.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, self $viewer): void
    {
        match ($viewer->role?->scope) {
            Scope::All => null,
            // A regional role without a region sees no one but themselves.
            Scope::Region => $viewer->region_id
                ? $query->where('region_id', $viewer->region_id)
                : $query->whereKey($viewer->id),
            default => $query->whereKey($viewer->id),
        };
    }

    /** The same rule as scopeVisibleTo, for one person who is already loaded. */
    public function isVisibleTo(self $viewer): bool
    {
        return match ($viewer->role?->scope) {
            Scope::All => true,
            Scope::Region => $viewer->region_id ? $this->region_id === $viewer->region_id : $this->is($viewer),
            default => $this->is($viewer),
        };
    }
}

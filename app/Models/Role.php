<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\Scope;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property array<string, string> $permissions
 * @property Scope $scope
 * @property bool $is_owner
 */
#[Fillable(['name', 'description', 'permissions', 'scope'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'scope' => Scope::class,
            'is_owner' => 'boolean',
        ];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function level(Area $area): AccessLevel
    {
        if ($this->is_owner) {
            return AccessLevel::Manage;
        }

        return AccessLevel::tryFrom($this->permissions[$area->value] ?? '') ?? AccessLevel::None;
    }

    /**
     * True when this role grants nothing beyond $other: staff can only hand out
     * access they hold themselves.
     */
    public function isWithin(self $other): bool
    {
        if ($other->is_owner) {
            return true;
        }

        if ($this->is_owner || ! $other->scope->includes($this->scope)) {
            return false;
        }

        foreach (Area::cases() as $area) {
            if (! $other->level($area)->includes($this->level($area))) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, string> area => level, every area present */
    public function permissionMap(): array
    {
        $map = [];

        foreach (Area::cases() as $area) {
            $map[$area->value] = $this->level($area)->value;
        }

        return $map;
    }
}

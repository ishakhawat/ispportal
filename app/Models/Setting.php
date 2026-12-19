<?php

namespace App\Models;

use App\Enums\SettingGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per settings screen. Read and write through App\Support\Settings.
 *
 * @property int $id
 * @property SettingGroup $group
 * @property array<string, mixed> $values
 * @property-read string $name
 */
#[Fillable(['group', 'values'])]
class Setting extends Model
{
    protected function casts(): array
    {
        return [
            'group' => SettingGroup::class,
            'values' => 'encrypted:array',
        ];
    }

    /**
     * Shown as the subject in the activity log.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => $this->group->label());
    }
}

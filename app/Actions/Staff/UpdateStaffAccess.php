<?php

namespace App\Actions\Staff;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateStaffAccess
{
    /**
     * @param  array<string, mixed>  $data  validated: role_id, region_id, is_active
     */
    public function handle(User $staff, array $data): User
    {
        return DB::transaction(function () use ($staff, $data) {
            $before = $staff->only(['role_id', 'region_id', 'is_active']);

            $staff->forceFill($data);
            $staff->unsetRelation('role');

            $this->keepOneActiveOwner($staff);

            $staff->save();

            AuditLog::record(AuditAction::StaffAccessChanged, $staff, $before, $staff->only(['role_id', 'region_id', 'is_active']));

            return $staff;
        });
    }

    /**
     * The company must never be left without an active owner. Owner rows are
     * locked so two admins demoting the last two owners at once cannot both win.
     */
    private function keepOneActiveOwner(User $staff): void
    {
        $wasOwner = $staff->getOriginal('is_active') && User::whereKey($staff->id)
            ->whereRelation('role', 'is_owner', true)->exists();

        if (! $wasOwner || ($staff->isOwner() && $staff->is_active)) {
            return;
        }

        $otherOwners = User::query()
            ->whereKeyNot($staff->id)
            ->where('is_active', true)
            ->whereRelation('role', 'is_owner', true)
            ->lockForUpdate()
            ->count();

        if ($otherOwners === 0) {
            throw ValidationException::withMessages([
                'role_id' => __('There must always be at least one active owner.'),
            ]);
        }
    }
}

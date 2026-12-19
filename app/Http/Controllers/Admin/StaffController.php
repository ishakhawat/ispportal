<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Staff\InviteStaff;
use App\Actions\Staff\UpdateStaffAccess;
use App\Enums\Scope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InviteStaffRequest;
use App\Http\Requests\Admin\UpdateStaffRequest;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        // shortcut: no paging; an ISP has hundreds of staff at most. Add paging past ~1,000.
        $staff = User::visibleTo($actor)
            ->with(['role:id,name,is_owner', 'region:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->only(['id', 'name']),
                'region' => $user->region?->only(['id', 'name']),
                'is_active' => $user->is_active,
                'two_factor' => $user->hasEnabledTwoFactorAuthentication(),
                'can_edit' => $actor->can('update', $user),
            ]);

        return Inertia::render('admin/staff/Index', [
            'staff' => $staff,
            'canInvite' => $actor->can('create', User::class),
            // Only roles and regions this person is allowed to hand out.
            'roles' => Role::orderBy('name')->get()
                ->filter(fn (Role $role) => $actor->role && $role->isWithin($actor->role))
                ->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name, 'needsRegion' => $role->scope !== Scope::All])
                ->values(),
            'regions' => Region::orderBy('name')
                ->when($actor->role?->scope !== Scope::All, fn ($query) => $query->whereKey($actor->region_id))
                ->get(['id', 'name']),
        ]);
    }

    public function store(InviteStaffRequest $request, InviteStaff $invite): RedirectResponse
    {
        $user = $invite->handle($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent to :email.', ['email' => $user->email])]);

        return to_route('admin.staff.index');
    }

    public function update(UpdateStaffRequest $request, User $staff, UpdateStaffAccess $update): RedirectResponse
    {
        $update->handle($staff, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Access updated for :name.', ['name' => $staff->name])]);

        return to_route('admin.staff.index');
    }
}

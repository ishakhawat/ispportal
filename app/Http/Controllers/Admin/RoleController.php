<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Roles\SaveRole;
use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\AuditAction;
use App\Enums\Scope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRoleRequest;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');

        $roles = Role::withCount('users')->orderByDesc('is_owner')->orderBy('name')->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'scope' => $role->scope->label(),
                'is_owner' => $role->is_owner,
                'users_count' => $role->users_count,
                'manages' => $role->areasAt(AccessLevel::Manage),
                'views' => $role->areasAt(AccessLevel::View),
                'can_edit' => $actor->can('update', $role),
                'can_delete' => $actor->can('delete', $role),
            ]);

        return Inertia::render('admin/roles/Index', [
            'roles' => $roles,
            'canCreate' => $actor->can('create', Role::class),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function store(SaveRoleRequest $request, SaveRole $save): RedirectResponse
    {
        $role = $save->handle($request->validated());

        return $this->saved(__('Role ":name" created.', ['name' => $role->name]));
    }

    public function edit(Request $request, Role $role): Response
    {
        return $this->form($request, $role);
    }

    public function update(SaveRoleRequest $request, Role $role, SaveRole $save): RedirectResponse
    {
        $save->handle($request->validated(), $role);

        return $this->saved(__('Role ":name" saved.', ['name' => $role->name]));
    }

    public function destroy(Role $role): RedirectResponse
    {
        AuditLog::record(AuditAction::RoleDeleted, $role, $role->only(['name', 'description', 'scope', 'permissions']));
        $role->delete();

        return $this->saved(__('Role ":name" deleted.', ['name' => $role->name]));
    }

    private function form(Request $request, ?Role $role): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');

        return Inertia::render('admin/roles/Edit', [
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'scope' => $role->scope->value,
                'permissions' => $role->permissionMap(),
            ] : null,
            'groups' => collect(Area::cases())
                ->groupBy(fn (Area $area) => $area->group())
                ->map(fn ($areas, string $label) => [
                    'label' => $label,
                    'areas' => $areas->map(fn (Area $area) => [
                        'value' => $area->value,
                        'label' => $area->label(),
                        'needs' => $area->needs()?->value,
                        'company_wide' => $area->isCompanyWide(),
                        'levels' => array_map(fn (AccessLevel $level) => [
                            'value' => $level->value,
                            'label' => $level->label(),
                            'description' => $area->description($level),
                            // Staff can only give access they have themselves.
                            'disabled' => ! $actor->canAccess($area, $level),
                        ], $area->levels()),
                    ]),
                ])->values(),
            'scopes' => array_map(fn (Scope $scope) => [
                'value' => $scope->value,
                'label' => $scope->label(),
                'hint' => $scope->description(),
            ], Scope::cases()),
        ]);
    }

    private function saved(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('admin.roles.index');
    }
}

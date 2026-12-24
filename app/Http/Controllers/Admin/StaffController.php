<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Staff\InviteStaff;
use App\Actions\Staff\UpdateStaffAccess;
use App\Enums\AccessLevel;
use App\Enums\AuditAction;
use App\Enums\Scope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InviteStaffRequest;
use App\Http\Requests\Admin\UpdateStaffRequest;
use App\Models\AuditLog;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class StaffController extends Controller
{
    public function index(Request $request, Settings $settings): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');

        $now = $settings->now();

        // shortcut: no paging; an ISP has hundreds of staff at most. Add paging past ~1,000.
        $staff = User::visibleTo($actor)
            ->withLastSignIn()
            // The whole role: UserPolicy compares its access with the viewer's.
            ->with(['role', 'region:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->only(['id', 'name']),
                'region' => $user->region?->only(['id', 'name']),
                'works_in' => $this->worksIn($user),
                'last_sign_in' => $this->ago($user->last_sign_in_at?->toImmutable()->timezone($now->getTimezone()), $now),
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
                ->map(fn (Role $role) => [
                    'id' => $role->id, 'name' => $role->name, 'needsRegion' => $role->scope !== Scope::All,
                    'is_owner' => $role->is_owner,
                    'manages' => $role->areasAt(AccessLevel::Manage),
                    'views' => $role->areasAt(AccessLevel::View),
                ])
                ->values(),
            'regions' => Region::visibleTo($actor)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(InviteStaffRequest $request, InviteStaff $invite): RedirectResponse
    {
        $this->sendInvitation($invite->handle($request->validated()), $invite);

        return to_route('admin.staff.index');
    }

    public function update(UpdateStaffRequest $request, User $staff, UpdateStaffAccess $update): RedirectResponse
    {
        $update->handle($staff, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Access updated for :name.', ['name' => $staff->name])]);

        return to_route('admin.staff.index');
    }

    /** The emailed link works for an hour; this sends a fresh one to someone who missed it. */
    public function invite(User $staff, InviteStaff $invite): RedirectResponse
    {
        $staff = User::withLastSignIn()->findOrFail($staff->id);
        abort_unless($staff->is_active && $staff->last_sign_in_at === null, 422, __('They have signed in already or are turned off.'));

        if ($this->sendInvitation($staff, $invite)) {
            AuditLog::record(AuditAction::StaffInvited, $staff);
        }

        return to_route('admin.staff.index');
    }

    /** The account stays when the email fails, so the message says how to send it again. */
    private function sendInvitation(User $staff, InviteStaff $invite): bool
    {
        try {
            $invite->send($staff);
        } catch (TransportExceptionInterface $e) {
            report($e);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The email to :email could not be sent. Check the mail server settings, then open this person and choose "Send invitation again".', ['email' => $staff->email])]);

            return false;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent to :email.', ['email' => $staff->email])]);

        return true;
    }

    /** Which records their role covers. */
    private function worksIn(User $user): ?string
    {
        return match ($user->role?->scope) {
            null => null,
            Scope::All => Scope::All->label(),
            Scope::Region => $user->region->name ?? 'No region',
            Scope::Own => implode(' · ', array_filter(['Own customers', $user->region?->name])),
        };
    }

    private function ago(?CarbonImmutable $at, CarbonImmutable $now): ?string
    {
        return match (true) {
            $at === null => null,
            $at->isSameDay($now) => 'Today, '.$at->format('g:i A'),
            $at->isSameDay($now->subDay()) => 'Yesterday, '.$at->format('g:i A'),
            default => $at->format('j M Y, g:i A'),
        };
    }
}

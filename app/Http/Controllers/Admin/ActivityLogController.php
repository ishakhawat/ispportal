<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\AuditAction;
use App\Enums\Scope;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Region;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    /** @var array<int, string> */
    private array $roleNames = [];

    /** @var array<int, string> */
    private array $regionNames = [];

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $filters = $request->validate([
            'action' => ['nullable', Rule::enum(AuditAction::class)],
            'user' => ['nullable', 'integer'],
        ]);

        // Regional viewers only see what staff in their region did.
        $visibleStaff = User::visibleTo($actor)->select('id');

        $logs = AuditLog::query()
            ->with(['user:id,name', 'subject'])
            ->when($actor->role?->scope !== Scope::All, fn ($query) => $query->whereIn('user_id', $visibleStaff))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($filters['user'] ?? null, fn ($query, $user) => $query->where('user_id', $user))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $this->roleNames = Role::pluck('name', 'id')->all();
        $this->regionNames = Region::pluck('name', 'id')->all();

        return Inertia::render('admin/activity/Index', [
            'logs' => $logs->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at->toIso8601String(),
                'by' => $log->user->name ?? __('Removed user'),
                'action' => $log->action->label(),
                'subject' => $this->subjectName($log),
                'changes' => $this->changes($log),
                'ip' => $log->ip,
            ]),
            'filters' => ['action' => $filters['action'] ?? null, 'user' => $filters['user'] ?? null],
            'actions' => AuditAction::options(),
            'staff' => User::visibleTo($actor)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $user) => ['value' => (string) $user->id, 'label' => $user->name]),
        ]);
    }

    private function subjectName(AuditLog $log): string
    {
        $subject = $log->subject;

        // A deleted role is gone, but its name is kept in the log entry.
        return $subject->name ?? $log->before['name'] ?? '#'.$log->getAttribute('subject_id');
    }

    /**
     * What changed, in words: [{field, from, to}], one row per changed value.
     *
     * @return list<array{field: string, from: string|null, to: string|null}>
     */
    private function changes(AuditLog $log): array
    {
        $before = $log->before ?? [];
        $after = $log->after ?? [];
        $rows = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            if ($key === 'permissions') {
                array_push($rows, ...$this->permissionChanges($before['permissions'] ?? [], $after['permissions'] ?? []));

                continue;
            }

            $from = $this->describe($key, $before[$key] ?? null);
            $to = $this->describe($key, $after[$key] ?? null);

            if ($from !== $to) {
                $rows[] = ['field' => $this->fieldLabel($key), 'from' => $from, 'to' => $to];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     * @return list<array{field: string, from: string|null, to: string|null}>
     */
    private function permissionChanges(array $before, array $after): array
    {
        $rows = [];

        foreach (Area::cases() as $area) {
            $from = AccessLevel::tryFrom($before[$area->value] ?? 'none') ?? AccessLevel::None;
            $to = AccessLevel::tryFrom($after[$area->value] ?? 'none') ?? AccessLevel::None;

            if ($from !== $to) {
                $rows[] = ['field' => $area->label(), 'from' => $from->label(), 'to' => $to->label()];
            }
        }

        return $rows;
    }

    private function describe(string $key, mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        return match ($key) {
            'role_id' => $this->roleNames[(int) $value] ?? __('Removed role'),
            'region_id' => $this->regionNames[(int) $value] ?? __('Removed region'),
            'is_active' => $value ? __('Can sign in') : __('Turned off'),
            'scope' => Scope::tryFrom((string) $value)?->label() ?? (string) $value,
            default => (string) $value,
        };
    }

    private function fieldLabel(string $key): string
    {
        return match ($key) {
            'role_id' => __('Role'),
            'region_id' => __('Region'),
            'is_active' => __('Status'),
            'scope' => __('Which records'),
            default => ucfirst($key),
        };
    }
}

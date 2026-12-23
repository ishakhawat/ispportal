<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Customers\FinishFieldJob;
use App\Concerns\FiberPortValidationRules;
use App\Concerns\LocationValidationRules;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
use App\Enums\FieldJobType;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\FieldJob;
use App\Models\User;
use App\Support\BillingCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Visits to customers. Staff who manage customers plan them; the technician it is
 * given to, or who takes it, finishes it.
 */
class FieldJobController extends Controller
{
    use FiberPortValidationRules, LocationValidationRules;

    public function __construct(private BillingCalendar $calendar) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(FieldJobStatus::class)],
        ]);
        $status = $filters['status'] ?? null;
        $today = $this->calendar->today()->toDateString();

        return Inertia::render('admin/jobs/Index', [
            'jobs' => FieldJob::visibleTo($actor)
                ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->whereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id')))
                ->when($status, fn (Builder $query, string $status) => $query->where('status', $status))
                ->with(['customer:id,code,name,phone,address', 'technician:id,name'])
                // To do first, the nearest date on top; closed ones newest first.
                ->orderByRaw('case status when ? then 0 else 1 end', [FieldJobStatus::Open->value])
                ->orderByRaw('case when status = ? and due_on is not null then due_on else ? end', [FieldJobStatus::Open->value, '9999-12-31'])
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (FieldJob $job) => [...$job->summary($today), 'customer' => $job->customer->only(['id', 'code', 'name', 'phone', 'address'])]),
            'open' => FieldJob::visibleTo($actor)->where('status', FieldJobStatus::Open)->count(),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $status ?? ''],
        ]);
    }

    public function show(Request $request, FieldJob $job): Response
    {
        $actor = $this->actor($request);
        $this->authorizeSee($actor, $job);
        $customer = $job->customer;
        $open = $job->status === FieldJobStatus::Open;
        $canPlan = $open && $actor->can('update', $customer);

        return Inertia::render('admin/jobs/Show', [
            'job' => [
                ...$job->summary($this->calendar->today()->toDateString()),
                'assigned_to' => (string) $job->assigned_to,
                'due_on' => $job->due_on?->toDateString(),
                'note' => $job->note,
                'result' => $job->result,
                'finished_at' => $job->finished_at?->timezone($this->calendar->today()->getTimezone())->format('j M Y, g:i a'),
                'created_by' => $job->creator->name,
            ],
            'customer' => [
                ...$customer->only(['id', 'code', 'name', 'phone', 'address', 'latitude', 'longitude', 'pppoe_username', 'mac_address', 'fiber_box_id', 'fiber_port', 'drop_length']),
                'package' => $customer->package->name,
                'pop' => $customer->pop->name,
                'connection_type' => $customer->connection_type->label(),
            ],
            'boxes' => $open ? FiberBox::options($customer->pop_id, $customer) : [],
            'turnsOn' => $job->type === FieldJobType::Installation && $customer->status === CustomerStatus::Pending,
            'canFinish' => $open && $this->canFinish($actor, $job),
            'canTake' => $open && $job->assigned_to === null && ! $canPlan,
            'canPlan' => $canPlan,
            'technicians' => $canPlan ? self::technicians($customer) : [],
        ]);
    }

    public function store(Request $request, Customer $customer): RedirectResponse
    {
        $actor = $this->actor($request);
        $values = $request->validate([
            'type' => ['required', Rule::enum(FieldJobType::class)],
            ...$this->planRules($customer),
        ], $this->messages());

        $job = FieldJob::query()->create([...$values, 'customer_id' => $customer->id, 'status' => FieldJobStatus::Open, 'created_by' => $actor->id]);
        $this->log(AuditAction::FieldJobPlanned, $job);

        return $this->done(__('Technician job added.'), back());
    }

    public function update(Request $request, FieldJob $job): RedirectResponse
    {
        Gate::authorize('update', $job->customer);
        $this->open($job)->update($request->validate($this->planRules($job->customer), $this->messages()));
        $this->log(AuditAction::FieldJobPlanned, $job->refresh());

        return $this->done(__('Job saved.'), back());
    }

    public function take(Request $request, FieldJob $job): RedirectResponse
    {
        Gate::authorize('view', $job->customer);

        // One statement, so two technicians cannot both take it.
        $taken = FieldJob::query()->whereKey($job->id)->where('status', FieldJobStatus::Open)->whereNull('assigned_to')->update(['assigned_to' => $this->actor($request)->id]);

        if ($taken) {
            return $this->done(__('This job is yours.'), to_route('admin.jobs.show', $job));
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => __('Someone else has this job already.')]);

        return to_route('admin.jobs', ['status' => FieldJobStatus::Open->value]);
    }

    public function finish(Request $request, FieldJob $job, FinishFieldJob $finish): RedirectResponse
    {
        $actor = $this->actor($request);
        $this->authorizeSee($actor, $job);
        abort_unless($this->canFinish($actor, $job), 403);

        $values = $request->validate([
            'result' => ['required', 'string', 'max:500'],
            ...$this->locationRules(),
            ...$this->fiberPortRules($job->customer->pop_id, $request->integer('fiber_box_id'), $job->customer),
        ], ['result.required' => __('Write what you did.'), ...$this->locationMessages(), ...$this->fiberPortMessages()]);

        // No place sent keeps the saved one.
        $found = Arr::except($values, ['result', ...(isset($values['latitude']) ? [] : ['latitude', 'longitude'])]);
        $finish->handle($job, $values['result'], $found, $actor);

        return $this->done(__('Job finished.'), to_route('admin.jobs', ['status' => FieldJobStatus::Open->value]));
    }

    public function cancel(FieldJob $job): RedirectResponse
    {
        Gate::authorize('update', $job->customer);
        $this->open($job)->update(['status' => FieldJobStatus::Cancelled, 'finished_at' => now()]);
        $this->log(AuditAction::FieldJobCancelled, $job);

        return $this->done(__('Job cancelled.'), to_route('admin.jobs', ['status' => FieldJobStatus::Open->value]));
    }

    /**
     * Staff who may be sent to this customer.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function technicians(Customer $customer): array
    {
        return array_values(User::query()->where('is_active', true)->with('role')->orderBy('name')->get()
            ->filter(fn (User $user) => $user->can('view', $customer))
            ->map(fn (User $user) => ['value' => (string) $user->id, 'label' => $user->name.' · '.$user->role?->name])
            ->all());
    }

    /** @return array<string, mixed> */
    private function planRules(Customer $customer): array
    {
        return [
            'assigned_to' => ['nullable', 'integer', Rule::in(array_column(self::technicians($customer), 'value'))],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after:-1 year', 'before:+1 year'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['assigned_to.in' => __('Choose someone who works in this customer\'s region.')];
    }

    /** The one it is given to; whoever plans jobs; or anyone who sees it while nobody has it. */
    private function canFinish(User $actor, FieldJob $job): bool
    {
        return $job->assigned_to === null || $job->assigned_to === $actor->id || $actor->can('update', $job->customer);
    }

    private function authorizeSee(User $actor, FieldJob $job): void
    {
        abort_unless(FieldJob::visibleTo($actor)->whereKey($job->id)->exists(), 403);
    }

    private function open(FieldJob $job): FieldJob
    {
        abort_unless($job->status === FieldJobStatus::Open, 422, __('This job is already closed.'));

        return $job;
    }

    private function log(AuditAction $action, FieldJob $job): void
    {
        AuditLog::record($action, $job->customer, null, array_filter([
            'job' => $job->type->label(),
            'technician' => $job->technician?->name,
            'due_on' => $job->due_on?->toDateString(),
            'note' => $job->note,
        ]));
    }

    private function done(string $message, RedirectResponse $to): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $to;
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}

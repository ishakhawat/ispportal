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
use Carbon\CarbonImmutable;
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
            'status' => ['nullable', Rule::in(['open', 'late', 'free', 'done', 'cancelled'])],
            'job' => ['nullable', 'integer'],
        ]);
        $status = $filters['status'] ?? 'open';
        $closed = in_array($status, ['done', 'cancelled'], true);
        $today = $this->calendar->today();
        $open = fn () => FieldJob::visibleTo($actor)->where('status', FieldJobStatus::Open);
        $late = fn () => $open()->where('due_on', '<', $today->toDateString());
        $free = fn () => $open()->whereNull('assigned_to');
        $jobs = match ($status) {
            'late' => $late(),
            'free' => $free(),
            'open' => $open(),
            default => FieldJob::visibleTo($actor)->where('status', $status),
        };

        return Inertia::render('admin/jobs/Index', [
            'jobs' => $jobs
                ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->whereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id')))
                ->with(['customer:id,code,name,phone,address,latitude,longitude,region_id,reseller_id', 'technician:id,name'])
                // Closed ones newest first; the rest by day, "any day" last.
                ->when($closed, fn (Builder $query) => $query->latest('finished_at')->latest('id'), fn (Builder $query) => $query->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id'))
                ->paginate(25)
                ->withQueryString()
                ->through(fn (FieldJob $job) => [
                    ...$this->details($job, $today),
                    'finished' => $job->finished_at?->timezone($today->getTimezone())->format('j M Y'),
                    'mine' => $job->assigned_to === $actor->id,
                    'canPlan' => $actor->can('update', $job->customer),
                    'customer' => $job->customer->only(['name', 'phone', 'address', 'latitude', 'longitude']),
                ]),
            'counts' => ['open' => $open()->count(), 'late' => $late()->count(), 'free' => $free()->count()],
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $status],
            // Asked for by the "Give to" window, for one job.
            'technicians' => Inertia::optional(function () use ($open, $filters) {
                $customer = $open()->whereKey($filters['job'] ?? null)->firstOrFail()->customer;
                Gate::authorize('update', $customer);

                return self::technicians($customer);
            }),
        ]);
    }

    public function show(Request $request, FieldJob $job): Response
    {
        $actor = $this->actor($request);
        $this->authorizeSee($actor, $job);
        $customer = $job->customer;
        $today = $this->calendar->today();
        $open = $job->status === FieldJobStatus::Open;
        $canPlan = $open && $actor->can('update', $customer);

        return Inertia::render('admin/jobs/Show', [
            'job' => [
                ...$this->details($job, $today),
                'assigned_to' => (string) $job->assigned_to,
                'finished_at' => $job->finished_at?->timezone($today->getTimezone())->format('j M Y, g:i A'),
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
     * Staff who may be sent to this customer, and how many open jobs each has per date ('' is any day).
     *
     * @return list<array{value: string, label: string, busy: array<string, int>}>
     */
    public static function technicians(Customer $customer): array
    {
        $jobs = FieldJob::query()->where('status', FieldJobStatus::Open)->whereNotNull('assigned_to')->get(['assigned_to', 'due_on'])->groupBy('assigned_to');

        return array_values(User::query()->where('is_active', true)->with('role')->orderBy('name')->get()
            ->filter(fn (User $user) => $user->can('view', $customer))
            ->map(fn (User $user) => [
                'value' => (string) $user->id,
                'label' => $user->name.' · '.$user->role?->name,
                'busy' => $jobs->get($user->id)?->countBy(fn (FieldJob $job) => (string) $job->due_on?->toDateString())->all() ?? [],
            ])
            ->all());
    }

    /**
     * What the list and the job page both show.
     *
     * @return array<string, mixed>
     */
    private function details(FieldJob $job, CarbonImmutable $today): array
    {
        return [
            ...$job->summary($today->toDateString()),
            'day' => $this->day($job, $today),
            'days_late' => (int) $job->due_on?->diffInDays($today->toDateString()),
            'due_on' => $job->due_on?->toDateString(),
            'note' => $job->note,
            'result' => $job->result,
        ];
    }

    /**
     * The heading a job stands under in the list.
     *
     * @return array{title: string, date: string|null}
     */
    private function day(FieldJob $job, CarbonImmutable $today): array
    {
        $due = $job->due_on?->toDateString();
        $date = $job->due_on?->format('l, j M Y');

        return match (true) {
            $job->status !== FieldJobStatus::Open => ['title' => $job->status->label(), 'date' => null],
            $due === null => ['title' => __('Any day'), 'date' => null],
            $due < $today->toDateString() => ['title' => __('Late'), 'date' => null],
            $due === $today->toDateString() => ['title' => __('Today'), 'date' => $date],
            $due === $today->addDay()->toDateString() => ['title' => __('Tomorrow'), 'date' => $date],
            default => ['title' => $date, 'date' => null],
        };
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
}

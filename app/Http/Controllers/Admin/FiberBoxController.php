<?php

namespace App\Http\Controllers\Admin;

use App\Concerns\FiberPortValidationRules;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Enums\FiberFault;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveFiberBoxRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FiberBox;
use App\Models\Pop;
use App\Models\User;
use App\Support\FiberCheck;
use App\Support\PopSessions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Fiber boxes, and which customer is on which port. */
class FiberBoxController extends Controller
{
    use FiberPortValidationRules;

    /** Customers offered for a free port at once; the search finds the rest. */
    private const CANDIDATES = 8;

    /** Fills rows of 2, 3 and 4 cards. */
    private const PER_PAGE = 24;

    public function __construct(private readonly PopSessions $sessions) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['offline', 'free', 'full'])],
            'pop' => ['nullable', 'integer'],
        ]);

        $matching = fn (string $status): Builder => FiberBox::visibleTo($actor)
            ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query
                ->where(fn (Builder $query) => $query->where('code', 'like', "%{$text}%")->orWhere('place', 'like', "%{$text}%")))
            ->when($filters['pop'] ?? null, fn (Builder $query, int|string $pop) => $query->where('pop_id', $pop))
            ->when($status === 'offline', fn (Builder $query) => $query
                ->whereIn('id', $this->sessions->offline()->whereNotNull('fiber_box_id')->select('fiber_box_id')))
            ->when($status === 'free', fn (Builder $query) => $query->has('customers', '<', DB::raw('fiber_boxes.ports')))
            ->when($status === 'full', fn (Builder $query) => $query->has('customers', '>=', DB::raw('fiber_boxes.ports')));

        $boxes = $matching($filters['status'] ?? '')
            ->with(['pop:id,name', 'customers:id,fiber_box_id,fiber_port,status,connection_type'])
            // Zone by zone; the length puts B10 after B9.
            ->orderBy(Pop::query()->select('name')->whereColumn('pops.id', 'fiber_boxes.pop_id'))
            ->orderBy('pop_id')->orderByRaw('length(code)')->orderBy('code')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        $check = new FiberCheck($this->sessions, array_values(array_unique($boxes->pluck('pop_id')->all())));
        $all = FiberBox::visibleTo($actor);

        return Inertia::render('admin/fiber-boxes/Index', [
            'boxes' => $boxes->through(fn (FiberBox $box) => [
                ...$box->only(['id', 'code', 'place', 'pop_id']),
                'pop' => $box->pop->name,
                'ports' => $this->portStates($box, $check),
                'advice' => $check->box($box->id, $box->pop_id)->advice(),
                ...$check->counts($box->id),
            ]),
            'counts' => ['all' => $matching('')->count(), 'offline' => $matching('offline')->count(), 'free' => $matching('free')->count(), 'full' => $matching('full')->count()],
            'total' => [
                'boxes' => $all->count(),
                'ports' => (int) $all->sum('ports'),
                'used' => Customer::query()->whereIn('fiber_box_id', $all->select('id'))->count(),
            ],
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? '', 'pop' => (string) ($filters['pop'] ?? '')],
            'pops' => Pop::options($actor),
            'sizes' => FiberBox::SIZES,
            'canManage' => Gate::allows('manage-network'),
        ]);
    }

    /**
     * Port 1 first. Says nothing about who is on a port: not everyone here may see each customer.
     *
     * @return list<string> online, offline, suspended, unknown (never reports, such as a static IP) or free
     */
    private function portStates(FiberBox $box, FiberCheck $check): array
    {
        $customers = $box->customers->keyBy('fiber_port');

        return array_map(function (int $number) use ($customers, $check) {
            $customer = $customers->get($number);

            return match (true) {
                $customer === null => 'free',
                $customer->status === CustomerStatus::Suspended => 'suspended',
                default => match ($check->online($customer)) {
                    true => 'online',
                    false => 'offline',
                    null => 'unknown',
                },
            };
        }, range(1, $box->ports));
    }

    public function show(Request $request, FiberBox $fiberBox): Response
    {
        $actor = $this->actor($request);
        $this->authorizeBox($actor, $fiberBox);
        $find = $request->validate(['find' => ['nullable', 'string', 'max:100']])['find'] ?? null;
        $check = new FiberCheck($this->sessions, [$fiberBox->pop_id]);
        $fault = $check->box($fiberBox->id, $fiberBox->pop_id);
        $used = $fiberBox->customers()->pluck('id', 'fiber_port');
        $customers = Gate::allows('viewAny', Customer::class) ? Customer::visibleTo($actor)->where('fiber_box_id', $fiberBox->id)->get()->keyBy('fiber_port') : collect();
        $canManage = Gate::allows('manage-network');

        return Inertia::render('admin/fiber-boxes/Show', [
            'box' => [
                ...$fiberBox->only(['id', 'code', 'place', 'ports', 'latitude', 'longitude']),
                'pop_id' => (string) $fiberBox->pop_id,
                'pop' => $fiberBox->pop->name,
                'fault' => $fault->value,
                ...$check->counts($fiberBox->id),
            ],
            'ports' => array_map(fn (int $number) => [
                'number' => $number,
                'used' => $used->has($number),
                // Null as well for someone this staff member may not see.
                'customer' => ($customer = $customers->get($number)) ? [
                    ...$customer->only(['id', 'name', 'code', 'drop_length']),
                    'online' => $check->online($customer),
                    'status' => $customer->status === CustomerStatus::Active ? null : $customer->status->label(),
                    'fault' => $check->customer($customer)->value,
                ] : null,
            ], range(1, $fiberBox->ports)),
            'guide' => FiberFault::guide(),
            // Only asked for while connecting someone to a free port.
            'candidates' => Inertia::optional(fn () => $canManage && Gate::allows('viewAny', Customer::class) ? $this->candidates($actor, $fiberBox, $find) : []),
            'pops' => $canManage ? Pop::options($actor) : [],
            'sizes' => FiberBox::SIZES,
            'canManage' => $canManage,
            'canPlan' => Gate::allows('create', Customer::class),
        ]);
    }

    public function store(SaveFiberBoxRequest $request): RedirectResponse
    {
        $box = FiberBox::query()->create($request->validated());
        AuditLog::record(AuditAction::FiberBoxCreated, $box, null, $this->snapshot($box));

        return $this->done(__('Fiber box :code added.', ['code' => $box->code]), to_route('admin.fiber-boxes.show', $box));
    }

    public function update(SaveFiberBoxRequest $request, FiberBox $fiberBox): RedirectResponse
    {
        $this->authorizeBox($this->actor($request), $fiberBox);
        $before = $this->snapshot($fiberBox);
        $fiberBox->update($request->validated());
        AuditLog::record(AuditAction::FiberBoxUpdated, $fiberBox, $before, $this->snapshot($fiberBox->refresh()));

        return $this->done(__('Fiber box :code saved.', ['code' => $fiberBox->code]), back());
    }

    public function destroy(Request $request, FiberBox $fiberBox): RedirectResponse
    {
        $this->authorizeBox($this->actor($request), $fiberBox);

        if ($fiberBox->customers()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Free every port before deleting this box.')]);

            return back();
        }

        AuditLog::record(AuditAction::FiberBoxDeleted, $fiberBox, $this->snapshot($fiberBox));
        $fiberBox->delete();

        return $this->done(__('Fiber box :code deleted.', ['code' => $fiberBox->code]), to_route('admin.fiber-boxes.index'));
    }

    /** Puts a customer on a free port of a box at their POP. */
    public function connect(Request $request, Customer $customer): RedirectResponse
    {
        abort_if($customer->status === CustomerStatus::Closed, 422);

        $values = $request->validate(
            $this->fiberPortRules($customer->pop_id, $request->integer('fiber_box_id'), $customer),
            $this->fiberPortMessages(),
        );
        abort_unless(isset($values['fiber_box_id']), 422);
        $this->change($customer, $values);

        return $this->done(__(':name is on port :port now.', ['name' => $customer->name, 'port' => $customer->fiber_port]), back());
    }

    public function disconnect(Customer $customer): RedirectResponse
    {
        $port = $customer->fiber_port;
        $this->change($customer, ['fiber_box_id' => null]);

        return $this->done(__('Port :port is free.', ['port' => $port]), back());
    }

    /** @param  array<string, mixed>  $values */
    private function change(Customer $customer, array $values): void
    {
        DB::transaction(function () use ($customer, $values) {
            $before = $customer->fiberSnapshot();
            $customer->update($values);
            AuditLog::record(AuditAction::FiberPortChanged, $customer, $before, $customer->refresh()->fiberSnapshot());
        });
    }

    /**
     * Customers of the box's POP without a box, the nearest first.
     *
     * @return list<array<string, mixed>>
     */
    private function candidates(User $actor, FiberBox $box, ?string $find): array
    {
        return array_values(Customer::visibleTo($actor)
            ->where('pop_id', $box->pop_id)
            ->where('status', '!=', CustomerStatus::Closed)
            ->whereNull('fiber_box_id')
            ->search($find)
            ->when($box->latitude !== null, fn (Builder $query) => $query->orderByRaw(
                'case when latitude is null then 1 else 0 end, abs(latitude - ?) + abs(longitude - ?)', [$box->latitude, $box->longitude]))
            ->orderBy('name')
            ->limit(self::CANDIDATES)
            ->get()
            ->map(fn (Customer $customer) => $customer->only(['id', 'name', 'code', 'address']))
            ->all());
    }

    /** @return array<string, mixed> */
    private function snapshot(FiberBox $box): array
    {
        return ['code' => $box->code, 'pop' => $box->pop->name, ...$box->only(['ports', 'place', 'latitude', 'longitude'])];
    }

    /** Staff outside the box's region may not touch it, even with the id. */
    private function authorizeBox(User $actor, FiberBox $box): void
    {
        abort_unless(FiberBox::visibleTo($actor)->whereKey($box->id)->exists(), 403);
    }

    private function done(string $message, RedirectResponse $to): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $to;
    }
}

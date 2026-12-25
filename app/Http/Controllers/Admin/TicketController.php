<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Support\OpenTicket;
use App\Actions\Support\ReplyToTicket;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OpenTicketRequest;
use App\Http\Requests\TicketMessageRequest;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\LineStatus;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Support requests from customers in the staff member's scope. Answering needs "manage" on customers. */
class TicketController extends Controller
{
    /** Customers offered at once in the "New ticket" window. */
    private const FOUND = 5;

    public function __construct(private Settings $settings, private LineStatus $lines) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', ...array_column(TicketStatus::cases(), 'value')])],
            'kind' => ['nullable', Rule::enum(TicketCategory::class)],
            'ticket' => ['nullable', 'integer'],
            'find' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? TicketStatus::Open->value;
        $kind = $filters['kind'] ?? null;
        $canAnswer = $actor->can('create', Customer::class);
        $waiting = fn () => Ticket::visibleTo($actor)->where('status', TicketStatus::Open);

        return Inertia::render('admin/tickets/Index', [
            'tickets' => fn () => $this->rows(Ticket::visibleTo($actor)
                ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->whereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id')))
                ->when($kind, fn (Builder $query, string $kind) => $query->where('category', $kind))
                ->when($status !== 'all', fn (Builder $query) => $query->where('status', $status))
                // Waiting: people without internet first, then who waits longest. Other lists show the newest first.
                ->when($status === TicketStatus::Open->value, fn (Builder $query) => $query
                    ->orderByRaw('case when category = ? then 0 else 1 end', [TicketCategory::NoInternet->value])
                    ->oldest('last_message_at')->oldest('id'), fn (Builder $query) => $query->latest('last_message_at')->latest('id'))),
            'waiting' => fn () => $waiting()->count(),
            'oldest' => fn () => ($ticket = $waiting()->oldest('last_message_at')->first()) ? $ticket->waited() : null,
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $status, 'kind' => $kind ?? 'all'],
            'kinds' => TicketCategory::options(),
            'canAnswer' => $canAnswer,
            // The one open in the ticket window.
            'ticket' => fn () => isset($filters['ticket']) ? $this->details(Ticket::visibleTo($actor)->findOrFail((int) $filters['ticket'])) : null,
            // Asked for by the "New ticket" window.
            'customers' => Inertia::optional(fn () => $canAnswer ? $this->find($actor, $filters['find'] ?? null) : []),
        ]);
    }

    public function store(OpenTicketRequest $request, OpenTicket $open): RedirectResponse
    {
        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        Gate::authorize('update', $customer);
        $ticket = $open->handle($customer, $request->enum('category', TicketCategory::class), $request->validated('body'), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ticket created.')]);

        return to_route('admin.tickets', ['ticket' => $ticket->id]);
    }

    public function reply(TicketMessageRequest $request, Ticket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        Gate::authorize('update', $ticket->customer);
        $reply->handle($ticket, $request->validated('body'), $this->actor($request));
        $close = $request->boolean('close');

        if ($close) {
            $ticket->update(['status' => TicketStatus::Closed]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $close ? __('Answer sent and ticket closed.') : __('Answer sent.')]);

        return back();
    }

    public function close(Ticket $ticket): RedirectResponse
    {
        Gate::authorize('update', $ticket->customer);
        $ticket->update(['status' => TicketStatus::Closed]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ticket closed.')]);

        return back();
    }

    /**
     * @param  Builder<Ticket>  $tickets
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    private function rows(Builder $tickets): LengthAwarePaginator
    {
        $timezone = $this->settings->now()->getTimezone()->getName();
        $page = $tickets->with(['customer.pop:id,name', 'lastMessage.user:id,name'])->paginate(25)->appends(request()->only(['search', 'status', 'kind']));
        $lines = $this->lines->of($page->getCollection()->where('status', TicketStatus::Open)->map(fn (Ticket $ticket) => $ticket->customer));

        return $page->through(fn (Ticket $ticket) => $this->row($ticket, $timezone, $lines[$ticket->customer_id] ?? null));
    }

    /**
     * @param  array{label: string, tone: string}|null  $line  only while the customer waits for us
     * @return array<string, mixed>
     */
    private function row(Ticket $ticket, string $timezone, ?array $line): array
    {
        return [
            ...$ticket->summary($timezone),
            'kind' => $ticket->category->value,
            'customer' => $ticket->customer->only(['code', 'name']),
            'message' => $ticket->preview(),
            'answered_by' => $ticket->lastMessage?->user?->name,
            'line' => $line,
            'waited' => $ticket->waited(),
            'late' => $ticket->last_message_at->lessThanOrEqualTo(now()->subDay()),
        ];
    }

    /** @return array<string, mixed> */
    private function details(Ticket $ticket): array
    {
        $timezone = $this->settings->now()->getTimezone()->getName();
        $customer = $ticket->customer;

        return [
            ...$ticket->summary($timezone),
            'waited' => $ticket->waited(),
            'customer' => [...$customer->only(['id', 'code', 'name', 'phone', 'address']), 'line' => $this->lines->of(collect([$customer]))[$customer->id]],
            'messages' => $ticket->messages()->with(['user:id,name', 'writer:id,name'])->get()->map(fn (TicketMessage $message) => [
                'id' => $message->id,
                'mine' => $message->user_id !== null,
                'person' => $message->user->name ?? $customer->name,
                'author' => $message->user->name ?? $customer->name.($message->writer ? ", written down by {$message->writer->name}" : ''),
                'body' => $message->body,
                ...$message->moment($timezone),
            ]),
            'wantsStaticIp' => $ticket->category === TicketCategory::StaticIp && ! $customer->staticIp()->exists(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function find(User $actor, ?string $text): array
    {
        if (trim((string) $text) === '') {
            return [];
        }

        $customers = Customer::visibleTo($actor)->search($text)->orderBy('name')->orderBy('id')->limit(self::FOUND)
            ->with(['pop:id,name', 'tickets' => fn (Relation $query) => $query->where('status', TicketStatus::Open)->latest('last_message_at')])
            ->get();
        $lines = $this->lines->of($customers);

        return array_values($customers->map(fn (Customer $customer) => [
            ...$customer->only(['id', 'code', 'name', 'phone']),
            'line' => $lines[$customer->id],
            // Already waiting, so nobody writes the same problem down twice.
            'waiting' => $customer->tickets->map(fn (Ticket $ticket) => ['id' => $ticket->id, 'category' => $ticket->category->label(), 'waited' => $ticket->waited()])->all(),
        ])->all());
    }
}

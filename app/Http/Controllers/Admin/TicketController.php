<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Support\ReplyToTicket;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\TicketMessageRequest;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Support requests from customers in the staff member's scope. Answering needs "manage" on customers. */
class TicketController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function index(Request $request): Response
    {
        $actor = $this->actor($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
        ]);
        $timezone = $this->settings->now()->getTimezone()->getName();

        return Inertia::render('admin/tickets/Index', [
            'tickets' => Ticket::visibleTo($actor)
                ->when($filters['search'] ?? null, fn (Builder $query, string $text) => $query->whereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id')))
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->with('customer:id,code,name')
                // Waiting tickets are worked oldest first; other lists show the newest first.
                ->orderBy('last_message_at', ($filters['status'] ?? null) === TicketStatus::Open->value ? 'asc' : 'desc')
                ->orderBy('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Ticket $ticket) => [...$ticket->summary($timezone), 'customer' => $ticket->customer->only(['id', 'code', 'name'])]),
            'waiting' => Ticket::visibleTo($actor)->where('status', TicketStatus::Open)->count(),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? ''],
        ]);
    }

    public function show(Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket->customer);
        $timezone = $this->settings->now()->getTimezone()->getName();

        return Inertia::render('admin/tickets/Show', [
            'ticket' => $ticket->summary($timezone),
            'customer' => $ticket->customer->only(['id', 'code', 'name', 'phone', 'address']),
            'messages' => $ticket->messages()->with('user:id,name')->get()->map(fn (TicketMessage $message) => [
                'id' => $message->id,
                'mine' => $message->user_id !== null,
                'author' => $message->user->name ?? $ticket->customer->name,
                'body' => $message->body,
                'at' => $message->created_at->timezone($timezone)->format('j M Y, g:i a'),
            ]),
            'canAnswer' => Gate::allows('update', $ticket->customer),
            'wantsStaticIp' => $ticket->category === TicketCategory::StaticIp && ! $ticket->customer->staticIp()->exists(),
        ]);
    }

    public function reply(TicketMessageRequest $request, Ticket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        Gate::authorize('update', $ticket->customer);
        $reply->handle($ticket, $request->validated('body'), $this->actor($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Answer sent.')]);

        return back();
    }

    public function close(Ticket $ticket): RedirectResponse
    {
        Gate::authorize('update', $ticket->customer);
        $ticket->update(['status' => TicketStatus::Closed]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Ticket closed.')]);

        return to_route('admin.tickets', ['status' => TicketStatus::Open->value]);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user('web');
    }
}

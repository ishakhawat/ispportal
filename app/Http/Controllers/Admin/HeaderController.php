<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Ticket;
use App\Support\Attention;
use App\Support\LineStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What the header of every admin page asks for by itself, after the page is shown. */
class HeaderController extends Controller
{
    private const FOUND = 5;

    /** The bell: only what this person may see, as on the dashboard. */
    public function attention(Request $request, Attention $attention): JsonResponse
    {
        return response()->json($attention->for($this->actor($request)));
    }

    /** The search window: the first few customers and tickets that match, in the staff member's scope. */
    public function search(Request $request, LineStatus $lines): JsonResponse
    {
        $actor = $this->actor($request);
        $text = $request->validate(['search' => ['required', 'string', 'min:2', 'max:100']])['search'];
        $number = ltrim($text, '#');
        $customers = Customer::visibleTo($actor)->search($text)
            ->with('pop:id,name')->orderBy('name')->orderBy('id')->limit(self::FOUND)->get();
        $line = $lines->of($customers);
        $tickets = Ticket::visibleTo($actor)
            ->where(fn (Builder $query) => $query
                ->whereIn('customer_id', Customer::visibleTo($actor)->search($text)->select('id'))
                // "#12" or "12" is also the ticket's own number.
                ->when(ctype_digit($number), fn (Builder $query) => $query->orWhere('id', $number)))
            ->with('customer:id,code,name')
            ->orderByRaw('case when status = ? then 0 else 1 end', [TicketStatus::Open->value])
            ->latest('last_message_at')->latest('id')->limit(self::FOUND)->get();

        return response()->json([
            'customers' => $customers->map(fn (Customer $customer) => [
                ...$customer->only(['id', 'code', 'name', 'phone']),
                'line' => $line[$customer->id],
            ]),
            'tickets' => $tickets->map(fn (Ticket $ticket) => [
                'id' => $ticket->id,
                'category' => $ticket->category->label(),
                'customer' => $ticket->customer->name,
                'status' => ['label' => $ticket->status->label(), 'tone' => $ticket->status->tone()],
            ]),
        ]);
    }
}

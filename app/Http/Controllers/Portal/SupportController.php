<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Support\OpenTicket;
use App\Actions\Support\ReplyToTicket;
use App\Enums\SettingGroup;
use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\OpenTicketRequest;
use App\Http\Requests\TicketMessageRequest;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Settings;
use App\Support\StaffVisit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in customer's support requests. Staff are shown as the company, never by name. */
class SupportController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function index(#[CurrentUser('customer')] Customer $customer): Response
    {
        $timezone = $this->settings->now()->getTimezone()->getName();
        $hasStaticIp = $customer->staticIp()->exists();

        return Inertia::render('portal/Support', [
            'tickets' => $customer->tickets()->latest('last_message_at')->latest('id')->paginate(10)->through(fn (Ticket $ticket) => $ticket->summary($timezone)),
            'categories' => array_values(array_filter(
                TicketCategory::options(),
                fn (array $option) => ! $hasStaticIp || $option['value'] !== TicketCategory::StaticIp->value,
            )),
            'hotline' => $this->settings->get(SettingGroup::Company)['phone'],
        ]);
    }

    public function store(OpenTicketRequest $request, #[CurrentUser('customer')] Customer $customer, OpenTicket $open): RedirectResponse
    {
        $ticket = $open->handle($customer, $request->enum('category', TicketCategory::class), $request->validated('body'), StaffVisit::staff());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sent. We text you when we answer.')]);

        return to_route('portal.support.show', $ticket);
    }

    public function show(#[CurrentUser('customer')] Customer $customer, Ticket $ticket): Response
    {
        abort_unless($ticket->customer_id === $customer->id, 404);
        $timezone = $this->settings->now()->getTimezone()->getName();
        $company = $this->settings->get(SettingGroup::Company)['name'];

        return Inertia::render('portal/Ticket', [
            'ticket' => $ticket->summary($timezone),
            'messages' => $ticket->messages->map(fn (TicketMessage $message) => [
                'id' => $message->id,
                'mine' => $message->user_id === null,
                'person' => $message->user_id === null ? $customer->name : $company,
                'author' => match (true) {
                    $message->user_id !== null => $company,
                    $message->written_by !== null => __('You, written down by :company', ['company' => $company]),
                    default => __('You'),
                },
                'body' => $message->body,
                ...$message->moment($timezone),
            ]),
        ]);
    }

    public function reply(TicketMessageRequest $request, #[CurrentUser('customer')] Customer $customer, Ticket $ticket, ReplyToTicket $reply): RedirectResponse
    {
        abort_unless($ticket->customer_id === $customer->id, 404);
        $reply->handle($ticket, $request->validated('body'), writer: StaffVisit::staff());

        return to_route('portal.support.show', $ticket);
    }
}

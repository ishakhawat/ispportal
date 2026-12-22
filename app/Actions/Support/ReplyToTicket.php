<?php

namespace App\Actions\Support;

use App\Actions\Sms\SendSms;
use App\Enums\SmsEvent;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A new message on a ticket: from staff it texts the customer, from the customer it waits for staff again. */
class ReplyToTicket
{
    public function __construct(private SendSms $sms) {}

    /**
     * @param  User|null  $staff  who answers; null when the customer writes
     */
    public function handle(Ticket $ticket, string $body, ?User $staff = null): void
    {
        DB::transaction(function () use ($ticket, $body, $staff) {
            $ticket->messages()->create(['user_id' => $staff?->id, 'body' => $body]);
            $ticket->update(['status' => $staff ? TicketStatus::Answered : TicketStatus::Open, 'last_message_at' => now()]);

            if ($staff) {
                $this->sms->handle($ticket->customer, SmsEvent::TicketAnswered, ['ticket' => (string) $ticket->id]);
            }
        });
    }
}

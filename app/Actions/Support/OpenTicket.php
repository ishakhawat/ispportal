<?php

namespace App\Actions\Support;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A customer asks for help, or for a static IP. */
class OpenTicket
{
    private const MAX_OPEN = 5;

    /**
     * @throws ValidationException when they have too many open, or already have or asked for a static IP
     */
    public function handle(Customer $customer, TicketCategory $category, string $body): Ticket
    {
        return DB::transaction(function () use ($customer, $category, $body) {
            // Locked, so a double click cannot pass the checks twice.
            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $open = $customer->tickets()->whereNot('status', TicketStatus::Closed);

            if ((clone $open)->count() >= self::MAX_OPEN) {
                throw ValidationException::withMessages(['body' => __('You already have :count open requests. Write on one of them instead.', ['count' => self::MAX_OPEN])]);
            }

            if ($category === TicketCategory::StaticIp) {
                if ($customer->staticIp()->exists()) {
                    throw ValidationException::withMessages(['category' => __('You already have a static IP.')]);
                }

                if ((clone $open)->where('category', $category)->exists()) {
                    throw ValidationException::withMessages(['category' => __('You already asked for a static IP. We will answer there.')]);
                }
            }

            $ticket = $customer->tickets()->create(['category' => $category, 'status' => TicketStatus::Open, 'last_message_at' => now()]);
            $ticket->messages()->create(['body' => $body]);

            return $ticket;
        });
    }
}

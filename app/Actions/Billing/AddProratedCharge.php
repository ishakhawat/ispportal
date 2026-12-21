<?php

namespace App\Actions\Billing;

use App\Enums\LineKind;
use App\Models\Customer;
use App\Models\InvoiceLine;
use App\Support\BillingCalendar;

/**
 * A change in the middle of time already billed (a static IP added or released,
 * an upgrade) is charged or credited for the days left, on the next bill.
 */
class AddProratedCharge
{
    public function __construct(private BillingCalendar $calendar) {}

    /**
     * @param  int  $monthly  paisa a month; negative for a credit
     */
    public function handle(Customer $customer, LineKind $kind, string $description, int $monthly): ?InvoiceLine
    {
        $until = $this->calendar->billedUntil($customer);

        if ($until === null || $monthly === 0) {
            return null;
        }

        $today = $this->calendar->today();
        $amount = $this->calendar->prorate(abs($monthly), $today, $until) * ($monthly < 0 ? -1 : 1);

        return InvoiceLine::query()->create([
            'customer_id' => $customer->id,
            'kind' => $kind,
            'description' => $description.' · '.$this->calendar->describe($today, $until),
            'amount' => $amount,
        ]);
    }
}

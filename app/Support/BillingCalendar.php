<?php

namespace App\Support;

use App\Enums\BillingCycle;
use App\Enums\SettingGroup;
use App\Models\Customer;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * Billing periods and money splitting, in the company's time zone. A period is
 * [start, end): the customer has paid time until end. With a fixed billing day
 * every period ends on that day of the month; otherwise a month after it starts.
 */
class BillingCalendar
{
    public function __construct(private Settings $settings) {}

    public function today(): CarbonImmutable
    {
        return $this->settings->now()->startOfDay();
    }

    /** Fair use counts a calendar month: the day it starts again. */
    public function fairUseResets(): CarbonImmutable
    {
        return $this->today()->startOfMonth()->addMonth();
    }

    /** Now, or the next 9 am when it is night. */
    public function daytime(): CarbonImmutable
    {
        $now = $this->settings->now()->toImmutable();

        return match (true) {
            $now->hour < 9 => $now->setTime(9, 0),
            $now->hour >= 21 => $now->addDay()->setTime(9, 0),
            default => $now,
        };
    }

    /** Customers get bills and reminders by SMS only from 9 am to 9 pm. */
    public function isDaytime(): bool
    {
        $hour = $this->settings->now()->hour;

        return $hour >= 9 && $hour < 21;
    }

    /**
     * The next period to bill: from when their paid time runs out, or from today for a
     * first bill or when paid time ran out while they were suspended (past days are not billed).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function nextPeriod(Customer $customer): array
    {
        $today = $this->today();
        $start = $customer->expires_at ? max($this->day($customer->expires_at->toDateString()), $today) : $today;

        return [$start, $this->periodEnd($start)];
    }

    public function periodEnd(CarbonImmutable $start): CarbonImmutable
    {
        $billing = $this->settings->get(SettingGroup::Billing);

        if (BillingCycle::from($billing['cycle']) === BillingCycle::Anniversary) {
            return $start->addMonthNoOverflow();
        }

        $end = $start->setDay((int) $billing['billing_day']);

        return $end->greaterThan($start) ? $end : $end->addMonthNoOverflow();
    }

    /**
     * The last day already billed for: the later of paid time and the newest bill.
     * Null when nothing is billed past today.
     */
    public function billedUntil(Customer $customer): ?CarbonImmutable
    {
        $until = max(
            $customer->expires_at?->toDateString(),
            Invoice::query()->where('customer_id', $customer->id)->max('period_end'),
        );

        if ($until === null) {
            return null;
        }

        $until = $this->day(substr((string) $until, 0, 10));

        return $until->greaterThan($this->today()) ? $until : null;
    }

    /**
     * A monthly amount for the days from $from to $end. The month is the one ending at
     * $end, so a whole period costs exactly the monthly amount. Rounded half up to the paisa.
     */
    public function prorate(int $monthly, CarbonImmutable $from, CarbonImmutable $end): int
    {
        $days = (int) $from->diffInDays($end);
        $month = (int) $end->subMonthNoOverflow()->diffInDays($end);

        if ($days >= $month) {
            return $monthly;
        }

        return intdiv($monthly * $days * 2 + $month, $month * 2);
    }

    /**
     * The VAT in a subtotal, and the total the customer pays.
     *
     * @return array{0: int, 1: int} [vat, total]
     */
    public function vat(int $subtotal): array
    {
        $tax = $this->settings->get(SettingGroup::Tax);
        $rate = (int) $tax['vat_rate']; // hundredths of a percent: 15% is 1500

        if (! $tax['vat_enabled'] || $rate === 0 || $subtotal <= 0) {
            return [0, $subtotal];
        }

        if ($tax['prices_include_vat']) {
            $vat = intdiv($subtotal * $rate * 2 + 10000 + $rate, (10000 + $rate) * 2);

            return [$vat, $subtotal];
        }

        $vat = intdiv($subtotal * $rate * 2 + 10000, 20000);

        return [$vat, $subtotal + $vat];
    }

    /** "1 Jan – 31 Jan 2027" for [start, end), in the page's language; describeForBill() for text that is saved. */
    public function describe(CarbonImmutable $start, CarbonImmutable $end): string
    {
        return $start->translatedFormat('j M').' – '.$end->subDay()->translatedFormat('j M Y');
    }

    /** describe() in English, for bill lines: staff read them too. */
    public function describeForBill(CarbonImmutable $start, CarbonImmutable $end): string
    {
        return $start->format('j M').' – '.$end->subDay()->format('j M Y');
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $this->today()->getTimezone())->startOfDay();
    }
}

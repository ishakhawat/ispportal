<?php

namespace App\Support;

use App\Models\Customer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a customer used, from the daily totals CollectUsage keeps. Bytes; days in the company's time zone. */
class UsageHistory
{
    public function __construct(private BillingCalendar $calendar) {}

    public function thisMonth(Customer $customer): int
    {
        return (int) $this->since($customer, $this->calendar->today()->startOfMonth())->sum(fn (object $row) => $row->download + $row->upload);
    }

    /**
     * The last 30 days, 12 weeks (Saturday first) and 12 months, oldest first,
     * with a zero for every period without traffic.
     *
     * @return array<'daily'|'weekly'|'monthly', list<array{label: string, download: int, upload: int}>>
     */
    public function periods(Customer $customer): array
    {
        $today = $this->calendar->today();
        $month = $today->startOfMonth();
        $week = $today->startOfWeek(CarbonInterface::SATURDAY);
        $rows = $this->since($customer, $month->subMonths(11));

        return [
            'daily' => $this->sum($rows, 30, fn (int $ago) => $today->subDays($ago), 'j M'),
            'weekly' => $this->sum($rows, 12, fn (int $ago) => $week->subWeeks($ago), 'j M'),
            'monthly' => $this->sum($rows, 12, fn (int $ago) => $month->subMonths($ago), 'M Y'),
        ];
    }

    /** @return Collection<int, \stdClass> */
    private function since(Customer $customer, CarbonImmutable $from): Collection
    {
        return DB::table('usage_daily')->where('customer_id', $customer->id)->where('day', '>=', $from->toDateString())->get(['day', 'download', 'upload']);
    }

    /**
     * @param  Collection<int, \stdClass>  $rows
     * @param  callable(int): CarbonImmutable  $startOf  the first day of the period that many periods ago; -1 is the next one
     * @return list<array{label: string, download: int, upload: int}>
     */
    private function sum(Collection $rows, int $count, callable $startOf, string $format): array
    {
        return array_map(function (int $ago) use ($rows, $startOf, $format) {
            $from = $startOf($ago);
            $inside = $rows->where('day', '>=', $from->toDateString())->where('day', '<', $startOf($ago - 1)->toDateString());

            return ['label' => $from->translatedFormat($format), 'download' => (int) $inside->sum('download'), 'upload' => (int) $inside->sum('upload')];
        }, range($count - 1, 0));
    }
}

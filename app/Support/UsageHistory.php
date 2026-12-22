<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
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

    /** Whether they used up the fair use of $package this month. */
    public function isOverFairUse(Customer $customer, Package $package): bool
    {
        return $package->fair_use_gb !== null && $this->thisMonth($customer) >= $package->fair_use_gb * Package::GB;
    }

    /**
     * The fair use of their package for the screens, or null when it has none.
     * "speed" is what they get over the limit; null when the package only notifies.
     *
     * @return array{gb: int, over: bool, speed: string|null, resets: string}|null
     */
    public function fairUse(Customer $customer): ?array
    {
        $package = $customer->package;

        if ($package->fair_use_gb === null) {
            return null;
        }

        $down = $package->speedOverFairUse($package->download_kbps);

        return [
            'gb' => $package->fair_use_gb,
            'over' => $customer->over_fair_use,
            'speed' => $down < $package->download_kbps ? Package::mbps($down).' / '.Package::mbps($package->speedOverFairUse($package->upload_kbps)) : null,
            'resets' => $this->calendar->fairUseResets()->translatedFormat('j M'),
        ];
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

    /**
     * Everyone the viewer may see together, for the last 30 days.
     *
     * @return list<array{label: string, download: int, upload: int}>
     */
    public function network(User $viewer): array
    {
        $today = $this->calendar->today();

        // shortcut: adds up every customer's days on each visit; keep one total per day and region above ~20,000 customers.
        $rows = DB::table('usage_daily')
            ->whereIn('customer_id', Customer::visibleTo($viewer)->select('id'))
            ->where('day', '>=', $today->subDays(29)->toDateString())
            ->groupBy('day')
            ->selectRaw('day, sum(download) as download, sum(upload) as upload')
            ->get();

        return $this->sum($rows, 30, fn (int $ago) => $today->subDays($ago), 'j M');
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

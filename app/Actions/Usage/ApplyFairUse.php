<?php

namespace App\Actions\Usage;

use App\Actions\Radius\SyncRadiusLogin;
use App\Actions\Sms\SendSms;
use App\Enums\CustomerStatus;
use App\Enums\SmsEvent;
use App\Models\Customer;
use App\Models\Package;
use App\Support\BillingCalendar;
use Illuminate\Support\Facades\DB;

/**
 * Slows down customers who used up their package's monthly fair use and tells
 * them once; gives full speed back when a new month starts or the limit is raised.
 */
class ApplyFairUse
{
    public function __construct(private BillingCalendar $calendar, private SyncRadiusLogin $radius, private SendSms $sms) {}

    /** @return int how many customers changed */
    public function handle(): int
    {
        // shortcut: adds up the month of every customer on each run; keep a running monthly total if this query gets slow.
        $used = DB::table('usage_daily')
            ->select('customer_id')
            ->selectRaw('SUM(download + upload) AS used')
            ->where('day', '>=', $this->calendar->today()->startOfMonth()->toDateString())
            ->groupBy('customer_id');
        $isOver = 'packages.fair_use_gb IS NOT NULL AND COALESCE(this_month.used, 0) >= packages.fair_use_gb * '.Package::GB;

        $changed = Customer::query()
            ->join('packages', 'packages.id', '=', 'customers.package_id')
            ->leftJoinSub($used, 'this_month', 'this_month.customer_id', '=', 'customers.id')
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('customers.over_fair_use', false)->whereRaw($isOver))
                ->orWhere(fn ($query) => $query->where('customers.over_fair_use', true)->whereRaw("NOT ({$isOver})")))
            ->get(['customers.id', 'customers.package_id', 'customers.over_fair_use']);

        if ($changed->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($changed) {
            foreach ([true, false] as $wasOver) {
                foreach ($changed->where('over_fair_use', $wasOver)->pluck('id')->chunk(500) as $ids) {
                    Customer::query()->whereKey($ids->all())->update(['over_fair_use' => ! $wasOver]);
                }
            }

            Package::query()->whereKey($changed->pluck('package_id')->unique()->all())->each(fn (Package $package) => $this->radius->updateSpeed($package));

            foreach ($changed->where('over_fair_use', false)->pluck('id')->chunk(500) as $ids) {
                Customer::query()->whereKey($ids->all())->where('status', CustomerStatus::Active)->with('package')->get()->each($this->tell(...));
            }
        });

        return $changed->count();
    }

    private function tell(Customer $customer): void
    {
        $this->sms->handle($customer, SmsEvent::FairUseReached, [
            'limit' => number_format((int) $customer->package->fair_use_gb),
            'speed' => Package::mbps($customer->package->speedOverFairUse($customer->package->download_kbps)).'bps',
            'reset' => $this->calendar->fairUseResets()->format('j M'),
        ]);
    }
}

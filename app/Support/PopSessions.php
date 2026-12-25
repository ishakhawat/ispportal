<?php

namespace App\Support;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who is online at each POP, from RADIUS accounting. Static IP customers do not use
 * RADIUS, so they are never counted.
 *
 * Routers report each session every 5 minutes. A router that lost its link or power
 * cannot say its customers left, so a session that was reported and then went quiet
 * counts as offline.
 */
class PopSessions
{
    /** Minutes without a report after which a session is over: three missed ones. */
    private const QUIET = 16;

    /** Customers last seen within this many minutes count as dropped lately. */
    public const LATELY = 30;

    /** How RADIUS knows a customer, by connection type. */
    private const LOGINS = [[ConnectionType::Pppoe, 'pppoe_username'], [ConnectionType::Dhcp, 'mac_address']];

    /** @return array<int, array{online: int, dropped: int, since: string|null}> by POP id */
    public function perPop(): array
    {
        $pops = [];

        foreach ($this->perCustomer() as $customers) {
            $rows = DB::query()->fromSub($customers, 'sessions')
                ->groupBy('pop_id')
                ->selectRaw('pop_id, sum(online) as online, sum(1 - online) as dropped, min(case when online = 0 then seen end) as since')
                ->get();

            foreach ($rows as $row) {
                $pop = $pops[$row->pop_id] ?? ['online' => 0, 'dropped' => 0, 'since' => null];
                $since = array_filter([$pop['since'], $row->since]);
                $pops[$row->pop_id] = [
                    'online' => $pop['online'] + (int) $row->online,
                    'dropped' => $pop['dropped'] + (int) $row->dropped,
                    'since' => $since === [] ? null : min($since),
                ];
            }
        }

        return $pops;
    }

    /** @param  EloquentBuilder<Customer>  $customers */
    public function countOnline(EloquentBuilder $customers): int
    {
        return array_sum(array_map(
            fn (Builder $query) => DB::query()->fromSub($query->whereIn('customers.id', (clone $customers)->select('id')), 'sessions')->where('online', 1)->count(),
            $this->perCustomer(),
        ));
    }

    /**
     * @param  list<int>  $popIds
     * @return array<int, bool> ids of the customers online at these POPs
     */
    public function onlineAt(array $popIds): array
    {
        return $this->online('customers.pop_id', $popIds);
    }

    /**
     * @param  list<int>  $customerIds
     * @return array<int, bool> ids of the ones online
     */
    public function onlineAmong(array $customerIds): array
    {
        return $this->online('customers.id', $customerIds);
    }

    /**
     * When each of these customers was last online, as far back as connection records are kept.
     *
     * @param  list<int>  $customerIds
     * @return array<int, string> times by customer id
     */
    public function lastSeen(array $customerIds): array
    {
        $seen = [];

        foreach ($customerIds === [] ? [] : self::LOGINS as [$type, $login]) {
            $seen += DB::table('radacct')
                ->join('customers', "customers.{$login}", '=', 'radacct.username')
                ->where('customers.connection_type', $type->value)
                ->whereIn('customers.id', $customerIds)
                ->groupBy('customers.id')
                ->selectRaw('customers.id, max(coalesce(radacct.acctstoptime, radacct.acctupdatetime, radacct.acctstarttime)) as seen')
                ->pluck('seen', 'id')->all();
        }

        return $seen;
    }

    /**
     * @param  list<int>  $values
     * @return array<int, bool>
     */
    private function online(string $column, array $values): array
    {
        $ids = [];

        foreach ($this->perCustomer() as $customers) {
            $ids += DB::query()->fromSub($customers->whereIn($column, $values), 'sessions')->where('online', 1)->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        }

        return $ids;
    }

    /** Customers who should be online but are not, by the same rule as FiberCheck. A query, so a page can filter the whole network. */
    public function offline(): Builder
    {
        $query = DB::table('customers')->where('customers.status', CustomerStatus::Active->value)
            ->where('customers.connection_type', '!=', ConnectionType::Static->value);

        foreach ($this->perCustomer() as $customers) {
            $query->whereNotIn('customers.id', DB::query()->fromSub($customers, 'sessions')->where('online', 1)->select('id'));
        }

        return $query;
    }

    /**
     * Active customers online now or seen lately, one query for each kind of login.
     *
     * @return list<Builder>
     */
    private function perCustomer(): array
    {
        $quiet = now()->subMinutes(self::QUIET)->toDateTimeString();
        $lately = now()->subMinutes(self::LATELY)->toDateTimeString();
        // A session never reported since it started is on until its stop record: not every DHCP server sends reports.
        $online = 'radacct.acctstoptime is null and (radacct.acctupdatetime is null or radacct.acctupdatetime <= radacct.acctstarttime or radacct.acctupdatetime >= ?)';

        return array_map(fn (array $login) => DB::table('radacct')
            ->join('customers', "customers.{$login[1]}", '=', 'radacct.username')
            ->where('customers.connection_type', $login[0]->value)
            ->where('customers.status', CustomerStatus::Active->value)
            ->where(fn (Builder $query) => $query
                ->where('radacct.acctstoptime', '>=', $lately)
                ->orWhere(fn (Builder $open) => $open->whereNull('radacct.acctstoptime')->where(fn (Builder $seen) => $seen
                    ->whereNull('radacct.acctupdatetime')
                    ->orWhereColumn('radacct.acctupdatetime', '<=', 'radacct.acctstarttime')
                    ->orWhere('radacct.acctupdatetime', '>=', $lately))))
            ->groupBy('customers.id', 'customers.pop_id')
            ->selectRaw("customers.id, customers.pop_id, max(case when {$online} then 1 else 0 end) as online, max(coalesce(radacct.acctstoptime, radacct.acctupdatetime)) as seen", [$quiet]),
            self::LOGINS);
    }
}

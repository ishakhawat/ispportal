<?php

namespace App\Actions\Usage;

use App\Models\Customer;
use App\Support\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Adds what each customer downloaded and uploaded since the last run to today's
 * usage. Routers send running totals every 5 minutes (interim updates), so the
 * difference from the totals seen last time is the new traffic. Input is what
 * the customer sent (upload), output what they received (download).
 */
class CollectUsage
{
    public function __construct(private Settings $settings) {}

    /** @return int how many sessions had new traffic */
    public function handle(): int
    {
        /** @var array<int, array{0: int, 1: int}> $totals customer id => [download, upload] */
        $totals = [];
        $seen = [];

        DB::table('radacct')
            ->leftJoin('radacct_seen', 'radacct_seen.radacctid', '=', 'radacct.radacctid')
            ->where(fn ($query) => $query->whereNull('radacct.acctstoptime')->orWhere('radacct.acctstoptime', '>=', now()->subDay()))
            ->select(['radacct.radacctid', 'radacct.username', 'radacct.acctinputoctets', 'radacct.acctoutputoctets', 'radacct_seen.input_octets as seen_in', 'radacct_seen.output_octets as seen_out'])
            ->chunkById(1000, function (Collection $rows) use (&$totals, &$seen) {
                $owners = $this->owners(array_values(array_unique(array_map(strval(...), $rows->pluck('username')->all()))));

                foreach ($rows as $row) {
                    $in = (int) $row->acctinputoctets;
                    $out = (int) $row->acctoutputoctets;
                    $up = $this->since($in, $row->seen_in);
                    $down = $this->since($out, $row->seen_out);

                    if ($up === 0 && $down === 0) {
                        continue;
                    }

                    $seen[] = ['radacctid' => $row->radacctid, 'input_octets' => $in, 'output_octets' => $out];

                    if ($id = $owners[$row->username] ?? null) {
                        $totals[$id] = [($totals[$id][0] ?? 0) + $down, ($totals[$id][1] ?? 0) + $up];
                    }
                }
            }, 'radacct.radacctid', 'radacctid');

        $day = $this->settings->now()->toDateString();

        // Usage and the counters move together: a failed run adds nothing, and the next one catches up.
        DB::transaction(function () use ($totals, $seen, $day) {
            foreach (array_chunk($totals, 500, true) as $chunk) {
                $today = DB::table('usage_daily')->where('day', $day)->whereIn('customer_id', array_keys($chunk))->get()->keyBy('customer_id');

                DB::table('usage_daily')->upsert(array_map(fn (int $id, array $bytes) => [
                    'customer_id' => $id,
                    'day' => $day,
                    'download' => (int) ($today[$id]->download ?? 0) + $bytes[0],
                    'upload' => (int) ($today[$id]->upload ?? 0) + $bytes[1],
                ], array_keys($chunk), $chunk), ['customer_id', 'day'], ['download', 'upload']);
            }

            foreach (array_chunk($seen, 500) as $chunk) {
                DB::table('radacct_seen')->upsert($chunk, ['radacctid'], ['input_octets', 'output_octets']);
            }
        });

        // Sessions that ended two days ago get no more updates.
        DB::table('radacct_seen')
            ->whereIn('radacctid', DB::table('radacct')->where('acctstoptime', '<', now()->subDays(2))->select('radacctid'))
            ->delete();

        return count($seen);
    }

    /** New bytes on a running counter. A smaller counter than last time was restarted, so all of it is new. */
    private function since(int $now, mixed $before): int
    {
        return $before === null || $now < (int) $before ? $now : $now - (int) $before;
    }

    /**
     * Customer ids by RADIUS username: the PPPoE username, or the MAC address for DHCP.
     *
     * @param  list<string>  $usernames
     * @return array<string, int>
     */
    private function owners(array $usernames): array
    {
        $owners = [];

        foreach (Customer::query()->whereIn('pppoe_username', $usernames)->orWhereIn('mac_address', $usernames)->get(['id', 'pppoe_username', 'mac_address']) as $customer) {
            foreach ([$customer->pppoe_username, $customer->mac_address] as $username) {
                if ($username !== null) {
                    $owners[$username] = $customer->id;
                }
            }
        }

        return $owners;
    }
}

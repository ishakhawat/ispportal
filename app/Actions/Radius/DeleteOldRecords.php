<?php

namespace App\Actions\Radius;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Deletes connection records and sign-in attempts older than the days they must
 * be kept (services.network.keep_records_days). Customers' daily usage is kept.
 */
class DeleteOldRecords
{
    /** @return int how many records were deleted */
    public function handle(): int
    {
        $before = now()->subDays(config()->integer('services.network.keep_records_days'));

        return $this->delete('radacct', 'radacctid', fn (Builder $query) => $query->where('acctstoptime', '<', $before))
            // Sessions whose stop record was lost never end; their last update tells.
            + $this->delete('radacct', 'radacctid', fn (Builder $query) => $query->whereNull('acctstoptime')->whereRaw('COALESCE(acctupdatetime, acctstarttime) < ?', [$before]))
            + $this->delete('radpostauth', 'id', fn (Builder $query) => $query->where('authdate', '<', $before));
    }

    /**
     * Reads the ids first and deletes by id, 1,000 at a time: one large delete would
     * lock the tables FreeRADIUS writes to, and nobody could sign in meanwhile.
     *
     * @param  callable(Builder): Builder  $old
     */
    private function delete(string $table, string $key, callable $old): int
    {
        $deleted = 0;

        while (($ids = $old(DB::table($table))->limit(1000)->pluck($key))->isNotEmpty()) {
            $deleted += DB::table($table)->whereIn($key, $ids)->delete();

            if ($table === 'radacct') {
                DB::table('radacct_seen')->whereIn('radacctid', $ids)->delete();
            }
        }

        return $deleted;
    }
}

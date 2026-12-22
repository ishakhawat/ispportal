<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;

/**
 * Runs one record's part of a scheduled job. An error is logged with the record
 * it happened on and the job goes on, so one customer never holds up the rest.
 */
class Isolated
{
    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T|null null when it failed
     */
    public static function run(Model $record, Closure $work): mixed
    {
        return Context::scope(fn () => rescue($work), ['record' => $record->getTable().' '.$record->getKey()]);
    }
}

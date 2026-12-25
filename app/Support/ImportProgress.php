<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * How far someone's customer import is, its result until the next one, and the
 * rows that wait. One import per person at a time, so one queued job at a time
 * writes here. In the cache: every server can read it and it goes away by itself.
 *
 * @phpstan-type Import array{id: string, checked: bool, total: int, done: int, created: int, skipped: int, failed: int, rows: list<array{line: int, name: string, errors: list<string>}>, lost: list<string>, moved_at: int}
 */
class ImportProgress
{
    /** Seconds without news after which the queue worker is probably not running. */
    private const STALLED = 300;

    /** @return Import|null */
    public function get(User $by): ?array
    {
        return Cache::get($this->key($by));
    }

    /** @param  Import  $import */
    public function put(User $by, array $import): void
    {
        Cache::put($this->key($by), [...$import, 'moved_at' => now()->getTimestamp()], now()->addDay());
    }

    /** @return array<string, mixed>|null what the import page shows */
    public function show(User $by): ?array
    {
        $import = $this->get($by);

        return $import === null ? null : [
            ...array_diff_key($import, ['id' => 0, 'moved_at' => 0]),
            'state' => match (true) {
                $import['done'] >= $import['total'] => 'finished',
                $import['moved_at'] < now()->getTimestamp() - self::STALLED => 'stalled',
                default => 'running',
            },
        ];
    }

    /**
     * The rows hold router passwords and NIDs, so they wait encrypted.
     *
     * @param  array<int, array<string, mixed>>  $rows  by line number
     */
    public function putRows(string $id, int $part, array $rows): void
    {
        Cache::put("customer-import:{$id}:{$part}", Crypt::encrypt($rows), now()->addDay());
    }

    /** @return array<int, array<string, mixed>>|null null when they are done or a day old */
    public function rows(string $id, int $part): ?array
    {
        $rows = Cache::get("customer-import:{$id}:{$part}");

        return $rows === null ? null : Crypt::decrypt($rows);
    }

    public function forgetRows(string $id, int $part): void
    {
        Cache::forget("customer-import:{$id}:{$part}");
    }

    private function key(User $by): string
    {
        return "customer-import:{$by->id}";
    }
}

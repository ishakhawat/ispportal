<?php

namespace App\Actions\Customers;

use App\Jobs\ImportCustomersPart;
use App\Models\User;
use App\Support\ImportProgress;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Puts a customer import in the queue, in parts that run one after another. It takes
 * the place of an earlier one that stalled: a job of that one stops by itself.
 */
class StartImport
{
    /** Customers in one part: about a second of work, so login codes on the same queue hardly wait. */
    public const PER_PART = 100;

    public function __construct(private ImportProgress $progress) {}

    /**
     * @param  iterable<int, array<string, mixed>>  $rows  line number => customer form fields, and maybe `_error`
     *
     * @throws ValidationException
     */
    public function handle(iterable $rows, User $by, bool $checkOnly): void
    {
        if (($this->progress->show($by)['state'] ?? null) === 'running') {
            throw ValidationException::withMessages(['import' => __('Wait until your import that is running now is done.')]);
        }

        $id = Str::random(20);
        $parts = 0;
        $total = 0;

        foreach (LazyCollection::make(fn () => yield from $rows)->chunk(self::PER_PART) as $chunk) {
            $this->progress->putRows($id, ++$parts, $chunk->all());
            $total += $chunk->count();
        }

        $this->progress->put($by, ['id' => $id, 'checked' => $checkOnly, 'total' => $total, 'done' => 0, 'created' => 0, 'skipped' => 0, 'failed' => 0, 'rows' => [], 'lost' => [], 'moved_at' => 0]);

        if ($parts > 0) {
            ImportCustomersPart::dispatch($id, 1, $by);
        }
    }
}

<?php

namespace App\Jobs;

use App\Actions\Customers\ImportCustomers;
use App\Actions\Customers\StartImport;
use App\Models\User;
use App\Support\ImportProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One part of a customer import; when done it queues the next. A part that breaks is reported by its lines and the rest goes on.
 *
 * @phpstan-import-type Import from ImportProgress
 */
class ImportCustomersPart implements ShouldQueue
{
    use Queueable;

    /** Never the whole job twice, it may have been saved just before a crash: customers without a username or MAC would be added again. */
    public int $tries = 1;

    public function __construct(public string $import, public int $part, public User $by) {}

    public function handle(ImportCustomers $import, ImportProgress $progress): void
    {
        $state = $progress->get($this->by);
        $rows = $progress->rows($this->import, $this->part);

        // Another import took its place, or it waited for more than a day.
        if ($state === null || $state['id'] !== $this->import || $rows === null) {
            return;
        }

        // An error saved nothing, so trying again is safe: the database may only have been busy with someone else.
        $report = retry([200, 1000], fn () => $import->handle($rows, $this->by, $state['checked']));

        foreach (['created', 'skipped', 'failed'] as $count) {
            $state[$count] += $report[$count];
        }

        $state['rows'] = array_slice([...$state['rows'], ...$report['rows']], 0, ImportCustomers::REPORT_LIMIT);

        $this->finish($progress, $state);
    }

    public function failed(): void
    {
        $progress = app(ImportProgress::class);
        $state = $progress->get($this->by);
        $rows = $progress->rows($this->import, $this->part);

        if ($state !== null && $state['id'] === $this->import && $rows !== null) {
            $state['lost'][] = array_key_first($rows).'–'.array_key_last($rows);
            $this->finish($progress, $state);
        }
    }

    /** @param  Import  $state */
    private function finish(ImportProgress $progress, array $state): void
    {
        $state['done'] = min($state['total'], $this->part * StartImport::PER_PART);
        $progress->put($this->by, $state);
        $progress->forgetRows($this->import, $this->part);

        if ($state['done'] < $state['total']) {
            self::dispatch($this->import, $this->part + 1, $this->by);
        }
    }
}

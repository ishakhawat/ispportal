<?php

namespace App\Actions\Customers;

use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Adds customers in bulk, each checked by the same rules as the customer form
 * and saved the same way (audit log, RADIUS login). One part of an import: a queued job
 * runs it. A row whose router username
 * or MAC is already a customer is skipped, so importing twice adds nobody twice.
 * Bad rows are reported, never half-saved. A check run rolls everything back.
 * A source can reject a row itself by giving it an `_error` message.
 */
class ImportCustomers
{
    /** Failed rows shown in the report; the rest are counted. */
    public const REPORT_LIMIT = 200;

    public function __construct(private SaveCustomer $save) {}

    /**
     * @param  iterable<int, array<string, mixed>>  $rows  line number => customer form fields, and maybe `_error`
     * @return array{created: int, skipped: int, failed: int, rows: list<array{line: int, name: string, errors: list<string>}>}
     */
    public function handle(iterable $rows, User $actor, bool $checkOnly): array
    {
        $report = ['created' => 0, 'skipped' => 0, 'failed' => 0, 'rows' => []];

        DB::beginTransaction();

        try {
            foreach ($rows as $line => $row) {
                if ($this->exists($row)) {
                    $report['skipped']++;

                    continue;
                }

                try {
                    if (isset($row['_error'])) {
                        throw ValidationException::withMessages(['row' => (string) $row['_error']]);
                    }

                    $this->save->handle($this->validated($row, $actor), [], null, $actor);
                    $report['created']++;
                } catch (ValidationException $e) {
                    $report['failed']++;

                    if (count($report['rows']) < self::REPORT_LIMIT) {
                        $report['rows'][] = ['line' => $line, 'name' => (string) ($row['name'] ?? ''), 'errors' => array_values(array_map(strval(...), Arr::flatten($e->errors())))];
                    }
                }
            }

            $checkOnly ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        return $report;
    }

    /** @param array<string, mixed> $row */
    private function exists(array $row): bool
    {
        $username = strtolower(trim((string) ($row['pppoe_username'] ?? '')));
        $mac = SaveCustomerRequest::normalizeMac((string) ($row['mac_address'] ?? ''));

        return ($username !== '' && Customer::query()->where('pppoe_username', $username)->exists())
            || ($mac !== null && Customer::query()->where('mac_address', $mac)->exists());
    }

    /**
     * Runs the customer form's own checks on one row.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validated(array $row, User $actor): array
    {
        $form = SaveCustomerRequest::create('/', 'POST', $row);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->setUserResolver(fn () => $actor);
        $form->validateResolved();

        return $form->values();
    }
}

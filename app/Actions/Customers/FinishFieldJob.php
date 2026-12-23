<?php

namespace App\Actions\Customers;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\CustomerStatus;
use App\Enums\FieldJobStatus;
use App\Enums\FieldJobType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\FieldJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes a visit. A finished new connection turns the waiting customer on, and billing
 * starts by itself. The place the technician stood is kept for the live map.
 */
class FinishFieldJob
{
    public function __construct(private SyncRadiusLogin $radius) {}

    /**
     * @param  array{latitude: float, longitude: float}|null  $place
     *
     * @throws ValidationException when it is no longer open
     */
    public function handle(FieldJob $job, string $result, ?array $place, User $by): void
    {
        DB::transaction(function () use ($job, $result, $place, $by) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($job->customer_id);
            $job = FieldJob::query()->lockForUpdate()->findOrFail($job->id);

            if ($job->status !== FieldJobStatus::Open) {
                throw ValidationException::withMessages(['result' => __('This job is already closed.')]);
            }

            $job->update([
                'status' => FieldJobStatus::Done,
                'result' => $result,
                'finished_at' => now(),
                // Whoever did it, when nobody had taken it.
                'assigned_to' => $job->assigned_to ?? $by->id,
            ]);

            $before = $customer->status;

            if ($place) {
                $customer->forceFill($place)->save();
            }

            if ($job->type === FieldJobType::Installation && $before === CustomerStatus::Pending) {
                $customer->forceFill(['status' => CustomerStatus::Active])->save();
                $this->radius->handle($customer);
            }

            AuditLog::record(AuditAction::FieldJobFinished, $customer, ['status' => $before->value], [
                'status' => $customer->status->value,
                'job' => $job->type->label(),
                'result' => $result,
            ], $by);
        });
    }
}

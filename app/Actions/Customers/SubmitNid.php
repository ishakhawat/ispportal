<?php

namespace App\Actions\Customers;

use App\Enums\AuditAction;
use App\Enums\KycDocument;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Support\StaffVisit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** A customer sends their own NID. Staff still check it, and once they have, only staff change it. */
class SubmitNid
{
    public function __construct(private StoreKycDocument $documents) {}

    /**
     * @param  array<string, UploadedFile>  $uploads  by column
     *
     * @throws ValidationException when staff have checked it already
     */
    public function handle(Customer $customer, ?string $nid, array $uploads): void
    {
        $stored = [];

        try {
            foreach ($uploads as $column => $file) {
                $stored[$column] = $this->documents->handle($file, KycDocument::from($column));
            }

            $replaced = DB::transaction(function () use ($customer, $nid, $stored) {
                $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

                if ($customer->kyc_verified_at !== null) {
                    throw ValidationException::withMessages(['nid' => __('We have checked your NID already. Call us to change it.')]);
                }

                $replaced = array_filter(array_map(fn (string $column) => $customer->getAttribute($column), array_keys($stored)));
                $customer->forceFill([...$stored, ...($nid ? ['nid' => $nid] : [])])->save();
                AuditLog::record(AuditAction::NidSent, $customer, null, array_filter([
                    'nid' => $nid ? '(changed)' : null,
                    'kyc_documents' => $stored ? '(changed)' : null,
                    'by' => StaffVisit::by(),
                ]));

                return $replaced;
            });
        } catch (Throwable $e) {
            // Nothing was saved, so the new files point nowhere.
            array_map($this->documents->delete(...), $stored);

            throw $e;
        }

        array_map($this->documents->delete(...), $replaced);
    }
}

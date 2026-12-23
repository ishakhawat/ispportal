<?php

namespace App\Actions\Billing;

use App\Enums\AuditAction;
use App\Enums\WalletEntryKind;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts money in a reseller's wallet or takes it out. The reseller's row is locked,
 * so two bills paid at once cannot spend the same money.
 */
class AddWalletEntry
{
    /**
     * @throws ValidationException when the wallet has too little, or this receipt was already added
     */
    public function handle(int $resellerId, WalletEntryKind $kind, int $amount, ?User $by, ?Invoice $invoice = null, ?string $note = null, ?string $reference = null): WalletEntry
    {
        return DB::transaction(function () use ($resellerId, $kind, $amount, $by, $invoice, $note, $reference) {
            $reseller = User::query()->lockForUpdate()->findOrFail($resellerId);

            // Staff may correct below zero (a returned cheque); nobody pays a bill with money that is not there.
            if ($kind === WalletEntryKind::Bill && WalletEntry::balance($resellerId) + $amount < 0) {
                throw ValidationException::withMessages(['invoice' => __('There is not enough money in the wallet. Top it up first.')]);
            }

            if ($reference !== null && WalletEntry::query()->where('reseller_id', $resellerId)->where('reference', $reference)->exists()) {
                throw ValidationException::withMessages(['reference' => __('This receipt is already in the wallet.')]);
            }

            $entry = WalletEntry::query()->create([
                'reseller_id' => $resellerId,
                'kind' => $kind,
                'amount' => $amount,
                'invoice_id' => $invoice?->id,
                'note' => $note,
                'reference' => $reference,
                'created_by' => $by?->id,
            ]);

            // Bills are in the log already, as payments.
            if ($invoice === null) {
                AuditLog::record(AuditAction::WalletChanged, $reseller, null, array_filter([
                    'kind' => $kind->label(),
                    'amount' => $amount,
                    'reference' => $reference,
                    'reason' => $note,
                ]), $by);
            }

            return $entry;
        });
    }
}

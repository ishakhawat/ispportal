<?php

namespace App\Models;

use App\Enums\WalletEntryKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in a reseller's prepaid wallet (paisa). Lines are only ever added;
 * the balance is their sum.
 *
 * @property int $id
 * @property int $reseller_id
 * @property WalletEntryKind $kind
 * @property int $amount
 * @property int|null $invoice_id
 * @property string|null $note
 * @property string|null $reference
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read User $reseller
 * @property-read User|null $creator
 * @property-read Invoice|null $invoice
 */
class WalletEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kind' => WalletEntryKind::class, 'amount' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function reseller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reseller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public static function balance(int $resellerId): int
    {
        return (int) self::query()->where('reseller_id', $resellerId)->sum('amount');
    }
}

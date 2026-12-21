<?php

namespace App\Models;

use App\Enums\LineKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One charge or credit (negative amount, paisa). Without an invoice it waits
 * for the customer's next bill.
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $invoice_id
 * @property LineKind $kind
 * @property string $description
 * @property int $amount
 */
class InvoiceLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['kind' => LineKind::class, 'amount' => 'integer'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

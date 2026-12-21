<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money received for an invoice (paisa).
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $customer_id
 * @property PaymentGateway $method
 * @property int $amount
 * @property string|null $reference
 * @property string|null $gateway_txn_id
 * @property int|null $received_by
 * @property CarbonImmutable $paid_at
 * @property-read User|null $receiver
 */
class Payment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['method' => PaymentGateway::class, 'amount' => 'integer', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

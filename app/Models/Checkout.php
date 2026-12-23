<?php

namespace App\Models;

use App\Enums\CheckoutStatus;
use App\Enums\Currency;
use App\Enums\PaymentGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's attempt to pay an invoice online (paisa).
 *
 * @property int $id
 * @property string $reference
 * @property int $invoice_id
 * @property int $customer_id
 * @property PaymentGateway $gateway
 * @property int $amount
 * @property Currency $currency
 * @property CheckoutStatus $status
 * @property string|null $gateway_payment_id
 * @property string|null $gateway_txn_id
 * @property string|null $failure
 * @property-read Invoice $invoice
 * @property-read Customer $customer
 */
class Checkout extends Model
{
    /** Refunds above this (paisa; online payments are always in taka) need a second person. */
    public const REFUND_LIMIT = 500_000;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'amount' => 'integer',
            'currency' => Currency::class,
            'status' => CheckoutStatus::class,
            'refunded_at' => 'datetime',
        ];
    }

    public function refundNeedsApproval(): bool
    {
        return $this->amount > self::REFUND_LIMIT;
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Online payments of customers the viewer may see.
     *
     * @param  Builder<Checkout>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('customer_id', Customer::visibleTo($viewer)->select('id'));
    }
}

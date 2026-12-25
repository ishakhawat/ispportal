<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's bill for one period [period_start, period_end). Amounts are paisa.
 *
 * @property int $id
 * @property string|null $number
 * @property int $customer_id
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property CarbonImmutable $due_at
 * @property InvoiceStatus $status
 * @property Currency $currency
 * @property int $subtotal
 * @property int $vat
 * @property int $total
 * @property int $reseller_margin
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable $created_at
 * @property-read Customer $customer
 */
class Invoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_at' => 'date',
            'status' => InvoiceStatus::class,
            'currency' => Currency::class,
            'subtotal' => 'integer',
            'vat' => 'integer',
            'total' => 'integer',
            'reseller_margin' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Paid, unpaid, or overdue once the due date has passed.
     *
     * @return array{value: string, label: string, tone: string}
     */
    public function state(CarbonInterface $today): array
    {
        if ($this->status === InvoiceStatus::Unpaid && $this->due_at->toDateString() < $today->toDateString()) {
            return ['value' => 'overdue', 'label' => __('Overdue'), 'tone' => 'danger'];
        }

        return ['value' => $this->status->value, 'label' => $this->status->label(), 'tone' => $this->status->tone()];
    }

    /**
     * Invoices of customers the viewer may see.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('customer_id', Customer::visibleTo($viewer)->select('id'));
    }

    /**
     * Unpaid bills past their due date.
     *
     * @param  Builder<Invoice>  $query
     */
    public function scopeOverdue(Builder $query, CarbonImmutable $today): void
    {
        $query->where('status', InvoiceStatus::Unpaid)->whereDate('due_at', '<', $today->toDateString());
    }
}

<?php

namespace App\Models;

use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A customer's support request. Written only by OpenTicket and ReplyToTicket.
 *
 * @property int $id
 * @property int $customer_id
 * @property TicketCategory $category
 * @property TicketStatus $status
 * @property CarbonImmutable $last_message_at
 * @property CarbonImmutable $created_at
 * @property-read Customer $customer
 * @property-read TicketMessage|null $lastMessage
 */
class Ticket extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => TicketCategory::class,
            'status' => TicketStatus::class,
            'last_message_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<TicketMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->orderBy('id');
    }

    /** @return HasOne<TicketMessage, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(TicketMessage::class)->latestOfMany();
    }

    /**
     * Tickets of customers the viewer may see.
     *
     * @param  Builder<Ticket>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('customer_id', Customer::visibleTo($viewer)->select('id'));
    }

    /** How long since the last message, e.g. "3 hours". */
    public function waited(): string
    {
        return $this->last_message_at->diffForHumans(['syntax' => CarbonInterface::DIFF_ABSOLUTE]);
    }

    /** The start of the last message, for lists. */
    public function preview(): string
    {
        return Str::limit(Str::squish((string) $this->lastMessage?->body), 200);
    }

    /**
     * What both the portal and the console show of a ticket.
     *
     * @return array{id: int, category: string, status: array{value: string, label: string, tone: string}, updated: string}
     */
    public function summary(string $timezone): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->label(),
            'status' => ['value' => $this->status->value, 'label' => $this->status->label(), 'tone' => $this->status->tone()],
            'updated' => $this->last_message_at->timezone($timezone)->translatedFormat('j M Y, g:i A'),
        ];
    }
}

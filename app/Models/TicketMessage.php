<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $ticket_id
 * @property int|null $user_id the staff member who wrote it; null means the customer
 * @property int|null $written_by the staff member who wrote down the customer's words
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 * @property-read User|null $writer
 */
class TicketMessage extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by');
    }

    /**
     * When it was written: the day it stands under, and the time.
     *
     * @return array{day: string, at: string}
     */
    public function moment(string $timezone): array
    {
        $written = $this->created_at->timezone($timezone);

        return [
            'day' => match (true) {
                $written->isToday() => __('Today'),
                $written->isYesterday() => __('Yesterday'),
                default => $written->translatedFormat('j M Y'),
            },
            'at' => $written->translatedFormat('g:i A'),
        ];
    }
}

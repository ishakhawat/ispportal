<?php

namespace App\Models;

use App\Enums\AccessLevel;
use App\Enums\Area;
use App\Enums\FieldJobStatus;
use App\Enums\FieldJobType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visit to a customer by a technician.
 *
 * @property int $id
 * @property int $customer_id
 * @property FieldJobType $type
 * @property FieldJobStatus $status
 * @property int|null $assigned_to
 * @property int $created_by
 * @property CarbonImmutable|null $due_on
 * @property string|null $note
 * @property string|null $result
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 * @property-read Customer $customer
 * @property-read User|null $technician
 * @property-read User $creator
 */
class FieldJob extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => FieldJobType::class,
            'status' => FieldJobStatus::class,
            'due_on' => 'date',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Jobs at customers the viewer may see. Technicians, who cannot change customers,
     * see only their own jobs and the ones nobody has yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('customer_id', Customer::visibleTo($viewer)->select('id'));

        if (! $viewer->canAccess(Area::Customers, AccessLevel::Manage)) {
            $query->where(fn (Builder $query) => $query->whereNull('assigned_to')->orWhere('assigned_to', $viewer->id));
        }
    }

    /**
     * What the lists show.
     *
     * @return array<string, mixed>
     */
    public function summary(string $today): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->label(),
            'kind' => $this->type->value,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label(), 'tone' => $this->status->tone()],
            'technician' => $this->technician?->name,
            'due' => $this->due_on?->format('j M Y'),
            'late' => $this->status === FieldJobStatus::Open && $this->due_on !== null && $this->due_on->toDateString() < $today,
        ];
    }
}

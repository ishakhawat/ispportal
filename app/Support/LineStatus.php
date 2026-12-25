<?php

namespace App\Support;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\Outage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** What support staff see first about a customer: is the line up, and if not, is there a known reason. */
class LineStatus
{
    public function __construct(private PopSessions $sessions) {}

    /**
     * @param  Collection<int, Customer>  $customers  with their pop loaded
     * @return array<int, array{label: string, tone: string}> by customer id
     */
    public function of(Collection $customers): array
    {
        $customers = $customers->keyBy('id');
        $online = $this->sessions->onlineAmong(array_values($customers->map(fn (Customer $customer) => $customer->id)->all()));
        $seen = $this->sessions->lastSeen(array_values($customers
            ->filter(fn (Customer $customer) => $customer->status === CustomerStatus::Active && ! isset($online[$customer->id]))
            ->map(fn (Customer $customer) => $customer->id)->all()));
        $down = Outage::query()->whereNull('ended_at')->whereIn('pop_id', $customers->pluck('pop_id')->unique())->pluck('pop_id')->flip();

        return $customers->map(fn (Customer $customer) => match (true) {
            $customer->status === CustomerStatus::Suspended => ['label' => $customer->suspended_unpaid ? __('Suspended, bill unpaid') : __('Suspended'), 'tone' => 'warning'],
            $customer->status !== CustomerStatus::Active => ['label' => $customer->status->label(), 'tone' => 'neutral'],
            isset($online[$customer->id]) => ['label' => __('Online'), 'tone' => 'success'],
            $down->has($customer->pop_id) => ['label' => __(':pop is down', ['pop' => $customer->pop->name]), 'tone' => 'danger'],
            $customer->connection_type === ConnectionType::Static => ['label' => __('Not known'), 'tone' => 'neutral'],
            isset($seen[$customer->id]) => ['label' => __('Offline :time', ['time' => CarbonImmutable::parse($seen[$customer->id])->diffForHumans(['syntax' => CarbonInterface::DIFF_ABSOLUTE])]), 'tone' => 'danger'],
            default => ['label' => __('Offline now'), 'tone' => 'danger'],
        })->all();
    }
}

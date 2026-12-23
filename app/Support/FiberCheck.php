<?php

namespace App\Support;

use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Enums\FiberFault;
use App\Models\Customer;

/**
 * Who is online on each fiber box of some POPs, and from that which part of a line to
 * check first. Counts every customer there, whoever is looking.
 */
class FiberCheck
{
    /** @var array<int, bool> */
    private array $online;

    /** @var array<int, array{online: int, offline: int}> */
    private array $boxes = [];

    /** @var array<int, array{online: int, offline: int}> */
    private array $pops = [];

    /** @param  list<int>  $popIds */
    public function __construct(PopSessions $sessions, array $popIds)
    {
        $this->online = $sessions->onlineAt($popIds);
        $customers = Customer::query()->whereIn('pop_id', $popIds)->where('status', CustomerStatus::Active)
            ->where('connection_type', '!=', ConnectionType::Static)->toBase()->get(['id', 'pop_id', 'fiber_box_id']);

        foreach ($customers as $customer) {
            $state = isset($this->online[$customer->id]) ? 'online' : 'offline';
            $this->pops[$customer->pop_id] ??= ['online' => 0, 'offline' => 0];
            $this->pops[$customer->pop_id][$state]++;

            if ($customer->fiber_box_id !== null) {
                $this->boxes[$customer->fiber_box_id] ??= ['online' => 0, 'offline' => 0];
                $this->boxes[$customer->fiber_box_id][$state]++;
            }
        }
    }

    /** Null when the portal cannot tell: a static IP, or not an active customer. */
    public function online(Customer $customer): ?bool
    {
        return $customer->status === CustomerStatus::Active && $customer->connection_type !== ConnectionType::Static
            ? isset($this->online[$customer->id])
            : null;
    }

    public function customer(Customer $customer): FiberFault
    {
        return match (true) {
            $this->online($customer) === null => FiberFault::NotReported,
            $this->online($customer) => FiberFault::None,
            $this->zoneIsDown($customer->pop_id) => FiberFault::Zone,
            $customer->fiber_box_id === null => FiberFault::NoBox,
            $this->counts($customer->fiber_box_id)['online'] > 0 => FiberFault::HomeCable,
            $this->counts($customer->fiber_box_id)['offline'] > 1 => FiberFault::Box,
            default => FiberFault::Alone,
        };
    }

    public function box(int $boxId, int $popId): FiberFault
    {
        ['online' => $online, 'offline' => $offline] = $this->counts($boxId);

        return match (true) {
            $online + $offline === 0 => FiberFault::NotReported,
            $offline === 0 => FiberFault::None,
            $this->zoneIsDown($popId) => FiberFault::Zone,
            $online > 0 => FiberFault::SomeHomes,
            $offline > 1 => FiberFault::Box,
            default => FiberFault::Alone,
        };
    }

    /** @return array{online: int, offline: int} */
    public function counts(int $boxId): array
    {
        return $this->boxes[$boxId] ?? ['online' => 0, 'offline' => 0];
    }

    /** One customer offline says nothing about the zone. */
    private function zoneIsDown(int $popId): bool
    {
        $pop = $this->pops[$popId] ?? ['online' => 0, 'offline' => 0];

        return $pop['online'] === 0 && $pop['offline'] > 1;
    }
}

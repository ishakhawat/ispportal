<?php

namespace App\Actions\Network;

use App\Enums\ConnectionType;
use App\Models\Customer;
use App\Models\Router;
use App\Network\Drivers;
use App\Network\RouterError;
use Illuminate\Support\Facades\Cache;

/**
 * A customer's speed right now, read from their queue on the routers at their
 * POP. Cached for 2 seconds, so a page open in several tabs costs one read.
 */
class ReadLiveSpeed
{
    public function __construct(private Drivers $drivers) {}

    /**
     * @return array{state: 'online', upload: int, download: int}|array{state: 'offline'|'unknown'}
     */
    public function handle(Customer $customer): array
    {
        // shortcut: only PPPoE has a queue named after the customer; DHCP and static IP customers need their queue name stored (Stage 2).
        if ($customer->connection_type !== ConnectionType::Pppoe || ! $customer->pppoe_username) {
            return ['state' => 'unknown'];
        }

        $key = "live-speed:{$customer->id}";
        /** @var array{state: 'online', upload: int, download: int}|array{state: 'offline'|'unknown'}|null $known */
        $known = Cache::get($key);

        if ($known) {
            return $known;
        }

        $speed = $this->read($customer, "<pppoe-{$customer->pppoe_username}>");
        // A router that does not answer is left alone for longer than the page waits between reads.
        Cache::put($key, $speed, $speed['state'] === 'unknown' ? 30 : 2);

        return $speed;
    }

    /**
     * @return array{state: 'online', upload: int, download: int}|array{state: 'offline'|'unknown'}
     */
    private function read(Customer $customer, string $queue): array
    {
        $failed = false;

        foreach (Router::query()->where('pop_id', $customer->pop_id)->orderBy('name')->get() as $router) {
            try {
                $rate = $this->drivers->for($router)->queueRate($router, $queue);
            } catch (RouterError) {
                $failed = true;

                continue;
            }

            if ($rate !== null) {
                return ['state' => 'online', ...$rate];
            }
        }

        // A router that could not be asked may have the session.
        return ['state' => $failed ? 'unknown' : 'offline'];
    }
}

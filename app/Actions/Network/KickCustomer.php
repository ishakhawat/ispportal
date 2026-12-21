<?php

namespace App\Actions\Network;

use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Router;
use App\Network\Drivers;
use App\Network\RouterError;

/**
 * Ends a customer's connection (PPPoE session or DHCP lease) so their router
 * connects again and picks up any change. Tries every router at their POP.
 */
class KickCustomer
{
    public function __construct(private Drivers $drivers) {}

    /**
     * Returns the names of the routers the customer was disconnected from; empty
     * when they were not online.
     *
     * @return list<string>
     *
     * @throws RouterError when no router could be asked
     */
    public function handle(Customer $customer): array
    {
        $kickedFrom = [];
        $errors = [];
        $routers = Router::query()->where('pop_id', $customer->pop_id)->orderBy('name')->get();

        foreach ($routers as $router) {
            try {
                $driver = $this->drivers->for($router);
                $ended = $customer->connection_type === ConnectionType::Dhcp
                    ? $driver->endLease($router, (string) $customer->mac_address)
                    : $driver->kick($router, (string) $customer->pppoe_username);

                if ($ended) {
                    $kickedFrom[] = $router->name;
                }
            } catch (RouterError $e) {
                $errors[] = "{$router->name}: {$e->getMessage()}";
            }
        }

        if ($routers->isEmpty()) {
            throw new RouterError(__('There is no router at :pop yet.', ['pop' => $customer->pop->name]));
        }

        // A router that could not be asked may still have the session.
        if ($kickedFrom === [] && $errors !== []) {
            throw new RouterError(implode(' ', $errors));
        }

        if ($kickedFrom !== []) {
            AuditLog::record(AuditAction::CustomerKicked, $customer, null, ['routers' => implode(', ', $kickedFrom)]);
        }

        return $kickedFrom;
    }
}

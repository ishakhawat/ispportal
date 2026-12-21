<?php

namespace App\Actions\Network;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Router;
use App\Network\RouterDriver;
use App\Network\RouterError;

/**
 * Ends a PPPoE customer's session so their router dials again and picks up any
 * change (speed, suspension). Tries every router at the customer's POP.
 */
class KickCustomer
{
    public function __construct(private RouterDriver $driver) {}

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
                if ($this->driver->kick($router, (string) $customer->pppoe_username)) {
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

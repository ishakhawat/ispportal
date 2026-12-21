<?php

namespace App\Actions\Network;

use App\Enums\RouterStatus;
use App\Models\Router;
use App\Network\Drivers;
use App\Network\RouterError;

/**
 * Reads a router's health and saves it on the router row.
 */
class CheckRouter
{
    public function __construct(private Drivers $drivers) {}

    /** Returns why the router could not be checked, or null when it answered. */
    public function handle(Router $router): ?string
    {
        try {
            $health = $this->drivers->for($router)->health($router);
        } catch (RouterError $e) {
            $router->forceFill([
                'status' => RouterStatus::Unreachable,
                'cpu_load' => null,
                'sessions' => null,
                'checked_at' => now(),
            ])->save();

            return $e->getMessage();
        }

        $router->forceFill([
            'status' => $health->cpuLoad >= RouterStatus::HIGH_LOAD ? RouterStatus::HighLoad : RouterStatus::Online,
            'version' => $health->version,
            'model' => $health->model,
            'cpu_load' => min(100, max(0, $health->cpuLoad)),
            'sessions' => $health->sessions,
            'checked_at' => now(),
        ])->save();

        return null;
    }
}

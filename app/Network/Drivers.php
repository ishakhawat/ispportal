<?php

namespace App\Network;

use App\Enums\RouterApi;
use App\Models\Router;

/**
 * Picks the driver for a router's RouterOS version.
 */
class Drivers
{
    public function for(Router $router): RouterDriver
    {
        return app(match ($router->api) {
            RouterApi::Rest => RestDriver::class,
            RouterApi::Api => ApiDriver::class,
        });
    }
}

<?php

namespace App\Network;

use App\Models\Router;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * RouterOS v7.9+ REST API over HTTPS (service www-ssl), on the management VPN.
 */
class RestDriver extends RouterOsDriver
{
    protected function resource(Router $router): array
    {
        return $this->send($router, fn (PendingRequest $http) => $http->get('system/resource'));
    }

    protected function print(Router $router, string $path, array $where, array $fields): array
    {
        return array_values($this->send($router, fn (PendingRequest $http) => $http->get($path, [...$where, '.proplist' => implode(',', $fields)])));
    }

    protected function run(Router $router, string $path, string $command, array $args): void
    {
        $this->send($router, fn (PendingRequest $http) => $http->post("{$path}/{$command}", $args));
    }

    protected function count(Router $router, string $path): int
    {
        return count($this->print($router, $path, [], ['.id']));
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     * @return array<array-key, mixed>
     */
    private function send(Router $router, callable $call): array
    {
        // shortcut: without verify_tls, the router's self-signed certificate is accepted; traffic stays on the management VPN. Pin each router's certificate once routers get proper ones.
        $http = Http::baseUrl("https://{$router->host}:{$router->port}/rest/")
            ->withBasicAuth($router->username, $router->password)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(8)
            ->withOptions(['verify' => $router->verify_tls]);

        try {
            return (array) $call($http)->throw()->json();
        } catch (ConnectionException) {
            throw new RouterError(__('Could not reach the router at :host. Check the management VPN and that the www-ssl service is on.', ['host' => $router->host]));
        } catch (RequestException $e) {
            throw new RouterError(match ($e->response->status()) {
                401 => __('The router refused the username or password.'),
                403 => __('The router user is not allowed to do this. Give its group read, write and api policies.'),
                default => __('The router answered with an error (:code).', ['code' => $e->response->status()]),
            });
        }
    }
}

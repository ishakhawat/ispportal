<?php

namespace App\Network;

use App\Models\Router;
use GuzzleHttp\Handler\StreamHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * RouterOS v7.9+ REST API over HTTPS (service www-ssl).
 */
class RestDriver extends RouterOsDriver
{
    protected function row(Router $router, string $path): array
    {
        return $this->send($router, fn (PendingRequest $http) => $http->get($path));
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
        // Guzzle's cURL handler has no way to accept one certificate only; its stream handler does.
        $http = Http::setHandler(new StreamHandler)->baseUrl("https://{$router->host}:{$router->port}/rest/")
            ->withBasicAuth($router->username, $router->password)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(8)
            ->withOptions($this->tls($router));

        try {
            return (array) $call($http)->throw()->json();
        } catch (ConnectionException $e) {
            throw str_contains($e->getMessage(), 'peer_fingerprint') ? RouterError::changedCertificate() : RouterError::unreachable($router);
        } catch (RequestException $e) {
            throw new RouterError(match ($e->response->status()) {
                401 => __('The router refused the username or password.'),
                403 => __('The router user is not allowed to do this. Give its group read, write and api policies.'),
                default => __('The router answered with an error (:code).', ['code' => $e->response->status()]),
            });
        }
    }

    /**
     * Trust the issuer of the router's certificate, or only the saved self-signed one:
     * the connection then ends before the password is sent.
     *
     * @return array<string, mixed>
     */
    private function tls(Router $router): array
    {
        if ($router->verify_tls) {
            return ['verify' => true];
        }

        if ($router->certificate === null) {
            throw RouterError::unknownCertificate();
        }

        return ['verify' => false, 'stream_context' => ['ssl' => ['peer_fingerprint' => ['sha256' => $router->fingerprint()]]]];
    }
}

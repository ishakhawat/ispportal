<?php

namespace App\Network;

use App\Models\Router;

/**
 * What the portal does on a MikroTik, written once. RestDriver (v7) and ApiDriver
 * (v6) only carry the commands: print, run and count.
 */
abstract class RouterOsDriver implements RouterDriver
{
    /**
     * The single row of a path such as system/resource.
     *
     * @return array<string, mixed>
     */
    abstract protected function resource(Router $router): array;

    /**
     * Rows of $path whose fields equal $where, with only $fields.
     *
     * @param  array<string, string>  $where
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    abstract protected function print(Router $router, string $path, array $where, array $fields): array;

    /**
     * Runs a command such as remove or set on $path.
     *
     * @param  array<string, string>  $args
     */
    abstract protected function run(Router $router, string $path, string $command, array $args): void;

    abstract protected function count(Router $router, string $path): int;

    public function health(Router $router): RouterHealth
    {
        $resource = $this->resource($router);

        return new RouterHealth(
            // "7.16.2 (stable)" → "7.16.2"
            version: isset($resource['version']) ? strtok((string) $resource['version'], ' ') ?: null : null,
            model: isset($resource['board-name']) ? (string) $resource['board-name'] : null,
            cpuLoad: (int) ($resource['cpu-load'] ?? 0),
            sessions: $this->count($router, 'ppp/active'),
        );
    }

    public function kick(Router $router, string $username): bool
    {
        return $this->removeWhere($router, 'ppp/active', ['name' => $username]);
    }

    public function endLease(Router $router, string $mac): bool
    {
        return $this->removeWhere($router, 'ip/dhcp-server/lease', ['mac-address' => $mac]);
    }

    public function setDns(Router $router, array $servers): void
    {
        foreach (['ppp/profile', 'ip/dhcp-server/network'] as $path) {
            foreach ($this->print($router, $path, [], ['.id']) as $row) {
                $this->run($router, $path, 'set', ['.id' => (string) $row['.id'], 'dns-server' => implode(',', $servers)]);
            }
        }
    }

    /**
     * @param  array<string, string>  $where
     */
    private function removeWhere(Router $router, string $path, array $where): bool
    {
        $rows = $this->print($router, $path, $where, ['.id']);

        foreach ($rows as $row) {
            $this->run($router, $path, 'remove', ['.id' => (string) $row['.id']]);
        }

        return $rows !== [];
    }
}

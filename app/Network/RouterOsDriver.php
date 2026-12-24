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
     * The settings of a path that has only one row, such as system/resource.
     *
     * @return array<string, mixed>
     */
    abstract protected function row(Router $router, string $path): array;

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
        $resource = $this->row($router, 'system/resource');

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

    public function queueRate(Router $router, string $queue): ?array
    {
        $rows = $this->print($router, 'queue/simple', ['name' => $queue], ['rate']);

        if ($rows === []) {
            return null;
        }

        // "1200000/18500000": the target's upload, then its download.
        [$upload, $download] = explode('/', (string) ($rows[0]['rate'] ?? '0/0')) + [0, 0];

        return ['upload' => (int) $upload, 'download' => (int) $download];
    }

    public function port(Router $router, string $interface): ?array
    {
        $row = $this->print($router, 'interface', ['name' => $interface], ['running', 'rx-byte', 'tx-byte'])[0] ?? null;

        return $row === null ? null : [
            'running' => ($row['running'] ?? 'false') === 'true',
            'rx' => (int) ($row['rx-byte'] ?? 0),
            'tx' => (int) ($row['tx-byte'] ?? 0),
        ];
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

    public function radiusProblem(Router $router, string $server): ?string
    {
        $on = fn (mixed $value): bool => in_array($value, ['true', 'yes', true], true);
        $entries = array_filter(
            $this->print($router, 'radius', ['address' => $server], ['service', 'disabled']),
            fn (array $entry) => ! $on($entry['disabled'] ?? 'false') && in_array('ppp', explode(',', (string) ($entry['service'] ?? '')), true),
        );

        if ($entries === []) {
            return __('The router has no RADIUS server at :server.', ['server' => $server]);
        }

        if (! $on($this->row($router, 'ppp/aaa')['use-radius'] ?? 'false')) {
            return __('PPPoE logins do not use RADIUS on :router.', ['router' => $router->name]);
        }

        return null;
    }

    public function secrets(Router $router): array
    {
        return array_map(fn (array $secret) => [
            'name' => (string) ($secret['name'] ?? ''),
            'password' => (string) ($secret['password'] ?? ''),
            'profile' => (string) ($secret['profile'] ?? 'default'),
            'comment' => (string) ($secret['comment'] ?? ''),
            'disabled' => ($secret['disabled'] ?? 'false') === 'true',
        ], $this->print($router, 'ppp/secret', [], ['name', 'password', 'profile', 'comment', 'disabled']));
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

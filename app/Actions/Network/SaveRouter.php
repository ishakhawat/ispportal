<?php

namespace App\Actions\Network;

use App\Enums\AuditAction;
use App\Enums\RouterConnection;
use App\Enums\RouterStatus;
use App\Enums\SettingGroup;
use App\Models\AuditLog;
use App\Models\Router;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds or edits a router, registers it as a FreeRADIUS client (nas) and logs it.
 * A new router gets a random RADIUS secret, which never changes after that, and a
 * random API password unless staff gave one.
 */
class SaveRouter
{
    public function __construct(private Settings $settings) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(array $values, ?Router $router = null, bool $newCertificate = false): Router
    {
        // One at a time, so two new routers never get the same WireGuard address.
        return Cache::lock('save-router', 10)->block(5, fn () => DB::transaction(function () use ($values, $router, $newCertificate) {
            $router ??= new Router;
            $before = $router->exists ? $this->snapshot($router) : null;

            $router->fill($values);

            if ($router->connection === RouterConnection::WireGuard && ($router->isDirty('connection') || ! $router->exists)) {
                $router->host = $this->nextWireGuardAddress();
            }

            $loginChanged = $router->isDirty('password');
            $router->password ??= Str::random(32);
            $router->radius_secret ??= Str::random(32);

            // Another address or way in may be another device: it must show who it is again.
            if ($newCertificate || $router->isDirty(['connection', 'host', 'port', 'api'])) {
                $router->forceFill(['certificate' => null, 'status' => RouterStatus::Unknown, 'problem' => null, 'cpu_load' => null, 'sessions' => null]);
            }

            if ($router->connection !== RouterConnection::WireGuard) {
                $router->wireguard_key = null;
            }

            $router->save();

            DB::table('nas')->updateOrInsert(['router_id' => $router->id], [
                'nasname' => $router->host,
                'shortname' => "router-{$router->id}",
                'secret' => $router->radius_secret,
                'description' => $router->name,
            ]);

            AuditLog::record(
                $before ? AuditAction::RouterUpdated : AuditAction::RouterCreated,
                $router,
                $before,
                [
                    ...$this->snapshot($router),
                    ...($loginChanged ? ['router_login' => __('(changed)')] : []),
                    ...($newCertificate ? ['certificate' => __('(changed)')] : []),
                ],
            );

            return $router;
        }));
    }

    /** The lowest free address of the tunnel network; the server has one of them. */
    private function nextWireGuardAddress(): string
    {
        [$server, $prefix] = explode('/', (string) $this->settings->get(SettingGroup::Network)['wireguard_address']) + [1 => '24'];
        $size = 2 ** (32 - (int) $prefix);
        $network = ip2long($server) & (0xFFFFFFFF << (32 - (int) $prefix));
        $taken = Router::query()->pluck('host')->push($server)->flip();

        for ($i = 1; $i < $size - 1; $i++) {
            $address = long2ip($network + $i);

            if (! $taken->has($address)) {
                return $address;
            }
        }

        throw ValidationException::withMessages(['connection' => __('Every WireGuard address is in use. Make the network larger in Network settings, such as /22.')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Router $router): array
    {
        return [
            'name' => $router->name,
            'pop' => $router->pop()->value('name'),
            'connection' => $router->connection->value,
            'host' => $router->host,
            'port' => $router->port,
            'api' => $router->api->value,
            'dns_servers' => $router->dns_servers,
            'username' => $router->username,
            'verify_tls' => $router->verify_tls,
        ];
    }
}

<?php

namespace App\Actions\Network;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds or edits a router, registers it as a FreeRADIUS client (nas) and logs it.
 * A new router gets a random RADIUS secret; it never changes after that.
 */
class SaveRouter
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(array $values, ?Router $router = null): Router
    {
        return DB::transaction(function () use ($values, $router) {
            $router ??= new Router;
            $before = $router->exists ? $this->snapshot($router) : null;

            $router->fill($values);
            $loginChanged = $router->isDirty('password');
            $router->radius_secret ??= Str::random(32);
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
                [...$this->snapshot($router), ...($loginChanged ? ['router_login' => __('(changed)')] : [])],
            );

            return $router;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Router $router): array
    {
        return [
            'name' => $router->name,
            'pop' => $router->pop()->value('name'),
            'host' => $router->host,
            'port' => $router->port,
            'api' => $router->api->value,
            'dns_servers' => $router->dns_servers,
            'username' => $router->username,
            'verify_tls' => $router->verify_tls,
        ];
    }
}

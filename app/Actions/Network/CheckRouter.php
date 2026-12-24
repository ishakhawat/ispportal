<?php

namespace App\Actions\Network;

use App\Enums\RouterConnection;
use App\Enums\RouterStatus;
use App\Models\Router;
use App\Network\Drivers;
use App\Network\RouterError;
use App\Network\RouterTls;

/**
 * Reads a router's health and saves it on the router row.
 */
class CheckRouter
{
    public function __construct(private Drivers $drivers, private RouterTls $tls) {}

    /**
     * Returns why the router could not be checked, or null when it answered.
     *
     * @param  string|null  $fingerprint  of its certificate, as printed on the router itself
     */
    public function handle(Router $router, ?string $fingerprint = null): ?string
    {
        try {
            $this->recognise($router, $fingerprint);
            $health = $this->drivers->for($router)->health($router);
        } catch (RouterError $e) {
            $router->forceFill([
                'status' => RouterStatus::Unreachable,
                'problem' => $e->getMessage(),
                'cpu_load' => null,
                'sessions' => null,
                'checked_at' => now(),
            ])->save();

            return $e->getMessage();
        }

        $router->forceFill([
            'status' => $health->cpuLoad >= RouterStatus::HIGH_LOAD ? RouterStatus::HighLoad : RouterStatus::Online,
            'problem' => null,
            'version' => $health->version,
            'model' => $health->model,
            'cpu_load' => min(100, max(0, $health->cpuLoad)),
            'sessions' => $health->sessions,
            'checked_at' => now(),
        ])->save();

        return null;
    }

    /**
     * Saves the certificate a router shows first; from then on the password goes only to
     * that one. On a private network or in the tunnel the first one is believed. Over the
     * internet anyone on the way could answer, so it must match what the router printed.
     */
    private function recognise(Router $router, ?string $fingerprint): void
    {
        if ($router->verify_tls || $router->certificate !== null) {
            return;
        }

        if ($router->connection === RouterConnection::PublicIp && $fingerprint === null) {
            throw new RouterError(__('Open Setup, run the commands on the router and paste the code it prints.'));
        }

        $router->certificate = $this->tls->certificate($router);

        if ($fingerprint !== null && ! hash_equals((string) $router->fingerprint(), $fingerprint)) {
            $router->certificate = null;

            throw new RouterError(__('The code does not match the certificate the portal sees, so no password was sent. Copy the code again. If it still differs, something else answers at this address.'));
        }

        $router->save();
    }
}

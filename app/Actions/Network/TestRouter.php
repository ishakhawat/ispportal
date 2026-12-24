<?php

namespace App\Actions\Network;

use App\Enums\SettingGroup;
use App\Models\Router;
use App\Network\Drivers;
use App\Network\RadiusClient;
use App\Network\RadiusReply;
use App\Network\RouterError;
use App\Network\RouterTls;
use App\Support\Settings;

/**
 * Tries each thing the portal needs from a router, and says what to do when one fails.
 */
class TestRouter
{
    /** A login nobody has: the router refuses it, and that signed answer proves requests arrive. */
    private const NOBODY = 'isp-portal-check';

    public function __construct(private RouterTls $tls, private CheckRouter $check, private Drivers $drivers, private RadiusClient $radius, private Settings $settings) {}

    /**
     * @return list<array{ok: bool|null, title: string, detail: string}> ok is null when it was not tried
     */
    public function handle(Router $router, ?string $fingerprint = null): array
    {
        $network = $this->settings->get(SettingGroup::Network);
        $portal = $router->connection->portalAddress($network);
        $server = $router->connection->radiusAddress($network);
        $later = __('Tried once the portal can sign in.');

        $error = $this->check->handle($router, $fingerprint);
        $reached = $error === null || $this->answers($router);
        $radius = $error ?? $this->radiusProblem($router, $server);
        $speed = $error === null ? $this->radius->disconnect($router, self::NOBODY, self::NOBODY) !== RadiusReply::NoAnswer : null;

        return [
            [
                'ok' => $reached,
                'title' => $reached ? __('The router answers') : __('The router does not answer'),
                'detail' => $reached ? "{$router->host}:{$router->port}" : (string) $error,
            ],
            [
                'ok' => $reached ? $error === null : null,
                'title' => $error === null || ! $reached ? __('The portal can sign in') : __('The portal cannot sign in'),
                'detail' => match (true) {
                    $error === null => __('RouterOS :version, CPU :cpu%', ['version' => $router->version ?? '?', 'cpu' => $router->cpu_load]),
                    $reached => $error,
                    default => __('Tried once the router answers.'),
                },
            ],
            [
                'ok' => $error === null ? $radius === null : null,
                'title' => $error !== null || $radius === null ? __('Customer logins go to RADIUS') : __('Customer logins do not go to RADIUS'),
                'detail' => match (true) {
                    $error !== null => $later,
                    $radius === null => __('RADIUS server :server', ['server' => $server]),
                    default => __(':problem Run the commands in Setup again.', ['problem' => $radius]),
                },
            ],
            [
                'ok' => $speed,
                'title' => $speed === false ? __('Speed changes and disconnects do not arrive') : __('Speed changes and disconnects arrive'),
                'detail' => match ($speed) {
                    null => $later,
                    true => __('UDP port 3799'),
                    false => __('Allow UDP port 3799 from :portal in the router\'s firewall, above any drop rule, or run the commands in Setup again.', ['portal' => $portal]),
                },
            ],
        ];
    }

    /** Whether anything listens there, when signing in failed. */
    private function answers(Router $router): bool
    {
        try {
            $this->tls->certificate($router);

            return true;
        } catch (RouterError) {
            return false;
        }
    }

    private function radiusProblem(Router $router, string $server): ?string
    {
        try {
            return $this->drivers->for($router)->radiusProblem($router, $server);
        } catch (RouterError $e) {
            return $e->getMessage();
        }
    }
}

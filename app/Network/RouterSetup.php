<?php

namespace App\Network;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\RouterApi;
use App\Enums\RouterConnection;
use App\Enums\SettingGroup;
use App\Models\Router;
use App\Support\Settings;

/**
 * The RouterOS commands that connect a router to the portal and FreeRADIUS, and what
 * the server needs for it. They hold the router's password and RADIUS secret, so only
 * staff who may change routers get them.
 *
 * Running them again changes only what they made before: their rules carry the comment
 * "ISP portal", and names that exist are updated, not added twice.
 */
class RouterSetup
{
    /** The router's end of the tunnel. */
    private const TUNNEL = 'isp-portal';

    /** Stands for the router's key until staff paste it; the page fills it in while they do. */
    public const CODE = '<code>';

    /**
     * Payment pages unpaid customers may still open; RouterOS resolves the names.
     * shortcut: a card's 3-D Secure step runs on the card bank's own site, which is
     * not listed, so walled-in customers pay by bKash; add hosts as they turn up.
     */
    private const PAY_SITES = [
        'tokenized.pay.bka.sh', 'payment.bkash.com', 'tokenized.sandbox.bka.sh', 'sandbox.payment.bkash.com',
        'api.mynagad.com', 'sandbox.mynagad.com',
        'securepay.sslcommerz.com', 'sandbox.sslcommerz.com',
    ];

    /** @var array<string, mixed> this server's addresses, from Network settings */
    private array $network;

    public function __construct(Settings $settings)
    {
        $this->network = $settings->get(SettingGroup::Network);
    }

    public function commands(Router $router): string
    {
        $portal = $router->connection->portalAddress($this->network);

        return implode("\n", [
            ...$router->connection === RouterConnection::WireGuard ? $this->tunnel($router, $portal) : [],
            ...$this->api($router, $portal),
            ...$this->radius($router, $portal),
            ...$this->firewall($router, $portal),
            ...$this->dns($router),
            ...$this->code($router),
        ])."\n";
    }

    /** What to do on the server so this router can get in. */
    public function server(Router $router): string
    {
        return match ($router->connection) {
            RouterConnection::WireGuard => implode("\n", [
                '# '.str($router->name)->squish(),
                '[Peer]',
                'PublicKey = '.($router->wireguard_key ?? self::CODE),
                "AllowedIPs = {$router->host}/32",
            ]),
            RouterConnection::Lan, RouterConnection::PublicIp => "sudo ufw allow proto udp from {$router->host} to any port 1812,1813",
        };
    }

    /** @return list<string> */
    private function tunnel(Router $router, string $portal): array
    {
        $name = self::TUNNEL;
        $prefix = str((string) $this->network['wireguard_address'])->after('/');
        $server = $this->network['public_address'];

        return [
            '# WireGuard tunnel to the portal. The router makes its own private key, which never leaves it.',
            ":if ([:len [/interface wireguard find where name={$name}]] = 0) do={/interface wireguard add name={$name} listen-port=13233}",
            "/ip address remove [find where interface={$name}]",
            "/ip address add address={$router->host}/{$prefix} interface={$name}",
            "/interface wireguard peers remove [find where interface={$name}]",
            "/interface wireguard peers add interface={$name} public-key=".$this->quote((string) $this->network['wireguard_public_key'])
                ." endpoint-address={$server} endpoint-port=".$this->network['wireguard_port']." allowed-address={$portal}/32 persistent-keepalive=25s",
        ];
    }

    /** @return list<string> */
    private function api(Router $router, string $portal): array
    {
        // v6 has no REST API: the portal uses the API over TLS instead.
        [$policy, $service] = $router->api === RouterApi::Rest ? ['read,write,api,rest-api', 'www-ssl'] : ['read,write,api', 'api-ssl'];
        $password = $this->quote($router->password);

        return [
            '# API user of the portal, which can sign in only from the portal',
            ":if ([:len [/user group find where name=portal]] = 0) do={/user group add name=portal policy={$policy}} else={/user group set [find where name=portal] policy={$policy}}",
            ":if ([:len [/user find where name=\"{$router->username}\"]] = 0) do={/user add name=\"{$router->username}\" group=portal address={$portal}/32 password={$password}} else={/user set [find where name=\"{$router->username}\"] group=portal address={$portal}/32 password={$password}}",
            '# Certificate for the encrypted API. A new certificate is usable only a moment after it is signed.',
            ':if ([:len [/certificate find where name=portal-api]] = 0) do={/certificate add name=portal-api common-name=portal-api key-size=2048 days-valid=3650; /certificate sign portal-api; :delay 5s}',
            "/ip service set {$service} certificate=portal-api address={$portal}/32 port={$router->port} tls-version=only-1.2 disabled=no",
        ];
    }

    /** @return list<string> */
    private function radius(Router $router, string $portal): array
    {
        $radius = $router->connection->radiusAddress($this->network);
        $secret = $this->quote($router->radius_secret);

        return [
            '# RADIUS: logins, usage and speed changes',
            '/radius remove [find where comment~"^ISP portal"]',
            "/radius add address={$radius} secret={$secret} src-address={$router->host} service=ppp,dhcp timeout=3s comment=\"ISP portal\"",
            // RouterOS takes speed changes only from addresses in this list, and the portal sends them.
            ...$radius === $portal ? [] : ["/radius add address={$portal} secret={$secret} src-address={$router->host} comment=\"ISP portal: speed changes\""],
            '/radius incoming set accept=yes port=3799',
            '/ppp aaa set use-radius=yes accounting=yes interim-update=5m',
        ];
    }

    /**
     * The rules go above all others: below a drop rule they would do nothing.
     *
     * @return list<string>
     */
    private function firewall(Router $router, string $portal): array
    {
        $unpaid = 'chain=forward src-address-list='.SyncRadiusLogin::UNPAID_LIST;
        $from = "src-address={$portal}".($router->connection === RouterConnection::WireGuard ? ' in-interface='.self::TUNNEL : '');
        // Customers open the portal on its public address; the tunnel is only for the router itself.
        $web = array_values(array_unique(array_filter([$router->connection === RouterConnection::Lan ? $portal : null, $this->network['public_address']])));

        return [
            '# Let the portal in, and only the portal',
            ...$this->onTop('/ip firewall filter', 'chain=input action=passthrough', [
                "chain=input action=accept protocol=tcp dst-port={$router->port} {$from} comment=\"ISP portal: API\"",
                "chain=input action=accept protocol=udp dst-port=3799 {$from} comment=\"ISP portal: speed changes\"",
                // RADIUS puts unpaid customers in this list; they reach only DNS, the portal and the payment pages.
                "{$unpaid} protocol=udp dst-port=53 action=accept comment=\"ISP portal: unpaid\"",
                ...array_map(fn (string $address) => "{$unpaid} dst-address={$address} action=accept comment=\"ISP portal: unpaid\"", $web),
                "{$unpaid} dst-address-list=pay-sites action=accept comment=\"ISP portal: unpaid\"",
                "{$unpaid} action=reject reject-with=icmp-admin-prohibited comment=\"ISP portal: unpaid\"",
            ]),
            '# Unpaid customers: payment pages stay open, and web pages open the portal',
            '/ip firewall address-list remove [find where comment~"^ISP portal"]',
            ...array_map(fn (string $host) => "/ip firewall address-list add list=pay-sites address={$host} comment=\"ISP portal: unpaid\"", self::PAY_SITES),
            ...$this->onTop('/ip firewall nat', 'chain=dstnat action=passthrough', [
                'chain=dstnat src-address-list='.SyncRadiusLogin::UNPAID_LIST." protocol=tcp dst-port=80 action=dst-nat to-addresses={$web[0]} to-ports=80 comment=\"ISP portal: unpaid\"",
            ]),
        ];
    }

    /**
     * Replaces the portal's rules in a firewall list with these, in this order, above
     * the others. An empty list gets a first rule to stand on, removed again after.
     *
     * @param  list<string>  $rules
     * @return list<string>
     */
    private function onTop(string $path, string $placeholder, array $rules): array
    {
        return [
            '{',
            "{$path} remove [find where comment~\"^ISP portal\"]",
            ":if ([:len [{$path} find where dynamic=no]] = 0) do={{$path} add {$placeholder} disabled=yes comment=\"ISP portal: first\"}",
            ":local first [:pick [{$path} find where dynamic=no] 0]",
            ...array_map(fn (string $rule) => "{$path} add {$rule} place-before=\$first", $rules),
            "{$path} remove [find where comment=\"ISP portal: first\"]",
            '}',
        ];
    }

    /** @return list<string> */
    private function dns(Router $router): array
    {
        return $router->dns_servers === null ? [] : [
            '# DNS servers customers get',
            "/ppp profile set [find] dns-server={$router->dns_servers}",
            "/ip dhcp-server network set [find] dns-server={$router->dns_servers}",
        ];
    }

    /**
     * The router prints what the portal must know to recognise it.
     *
     * @return list<string>
     */
    private function code(Router $router): array
    {
        return match ($router->connection) {
            RouterConnection::Lan => [],
            RouterConnection::WireGuard => ['# Copy the code this prints back to the portal', ':put [/interface wireguard get [find where name='.self::TUNNEL.'] public-key]'],
            RouterConnection::PublicIp => ['# Copy the code this prints back to the portal', ':put [/certificate get [find where name=portal-api] fingerprint]'],
        };
    }

    /** A RouterOS text value; in quotes, these three characters would end it or run code. */
    private function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\$').'"';
    }
}

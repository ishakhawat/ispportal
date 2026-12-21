<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Network\CheckRouter;
use App\Actions\Network\SaveRouter;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\RouterApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRouterRequest;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
use App\Network\Drivers;
use App\Network\RouterError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Network & bandwidth page: routers, their health and how to set them up.
 */
class RouterController extends Controller
{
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

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user('web');
        $canManage = Gate::allows('manage-network');

        return Inertia::render('admin/network/Index', [
            'routers' => Router::visibleTo($actor)
                ->with('pop:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (Router $router) => [
                    'id' => $router->id,
                    'name' => $router->name,
                    'pop' => ['id' => $router->pop_id, 'name' => $router->pop->name],
                    'host' => $router->host,
                    'port' => $router->port,
                    'api' => $router->api->value,
                    'username' => $router->username,
                    'verify_tls' => $router->verify_tls,
                    'dns_servers' => $router->dns_servers,
                    'status' => ['value' => $router->status->value, 'label' => $router->status->label(), 'tone' => $router->status->tone()],
                    'version' => $router->version,
                    'model' => $router->model,
                    'cpu_load' => $router->cpu_load,
                    'sessions' => $router->sessions,
                    'checked' => $router->checked_at?->diffForHumans(),
                    // Holds the RADIUS secret, so only for staff who may change routers.
                    'setup' => $canManage ? $this->setup($router) : null,
                ]),
            'pops' => Pop::options($actor),
            'apis' => array_map(fn (RouterApi $api) => ['value' => $api->value, 'label' => $api->label(), 'port' => $api->defaultPort()], RouterApi::cases()),
            'canManage' => $canManage,
        ]);
    }

    public function store(SaveRouterRequest $request, SaveRouter $save, CheckRouter $check, Drivers $drivers): RedirectResponse
    {
        $router = $save->handle($request->values());

        return $this->checked($router, $check, __('Router :name added.', ['name' => $router->name]), $this->pushDns($router, $drivers));
    }

    public function update(SaveRouterRequest $request, Router $router, SaveRouter $save, CheckRouter $check, Drivers $drivers): RedirectResponse
    {
        $this->authorizeScope($request, $router);
        $save->handle($request->values(), $router);

        return $this->checked($router, $check, __('Router :name saved.', ['name' => $router->name]), $this->pushDns($router, $drivers));
    }

    /** Sends newly saved DNS servers to the router; returns why it failed, or null. */
    private function pushDns(Router $router, Drivers $drivers): ?string
    {
        if ($router->dns_servers === null || ! ($router->wasRecentlyCreated || $router->wasChanged('dns_servers'))) {
            return null;
        }

        try {
            $drivers->for($router)->setDns($router, explode(',', $router->dns_servers));

            return null;
        } catch (RouterError $e) {
            return __('DNS servers were not sent (:error). Save again to retry.', ['error' => rtrim($e->getMessage(), '.')]);
        }
    }

    public function check(Request $request, Router $router, CheckRouter $check): RedirectResponse
    {
        $this->authorizeScope($request, $router);

        return $this->checked($router, $check, null);
    }

    /** Checks the router now and says how it went, with any earlier problem first. */
    private function checked(Router $router, CheckRouter $check, ?string $saved, ?string $problem = null): RedirectResponse
    {
        $error = $check->handle($router);
        $saved = trim($saved.' '.$problem);

        Inertia::flash('toast', $error === null && $problem === null
            ? ['type' => 'success', 'message' => trim($saved.' '.__(':name is :status: CPU :cpu%, :sessions sessions.', [
                'name' => $router->name,
                'status' => strtolower($router->status->label()),
                'cpu' => $router->cpu_load,
                'sessions' => number_format((int) $router->sessions),
            ]))]
            : ['type' => 'warning', 'message' => trim($saved.' '.$error)]);

        return to_route('admin.network');
    }

    private function authorizeScope(Request $request, Router $router): void
    {
        // Staff outside the router's region may not touch it, even with the id.
        abort_unless(Router::visibleTo($request->user('web'))->whereKey($router->id)->exists(), 403);
    }

    /** RouterOS commands that let the portal and FreeRADIUS work with this router. */
    private function setup(Router $router): string
    {
        $radius = config('services.network.radius_address') ?: '<RADIUS server IP>';
        $portal = config('services.network.portal_address') ?: '<portal IP>';
        $list = SyncRadiusLogin::UNPAID_LIST;
        // v6 has no REST API: the portal uses the API over TLS instead.
        [$policy, $service] = $router->api === RouterApi::Rest ? ['read,write,api,rest-api', 'www-ssl'] : ['read,write,api', 'api-ssl'];

        return implode("\n", [
            '# API user the portal signs in with (type the password you saved here)',
            "/user group add name=portal policy={$policy}",
            "/user add name={$router->username} group=portal address={$portal}/32 password=<password>",
            '# TLS for the API, reachable only from the portal',
            '/certificate add name=portal-api common-name=portal-api days-valid=3650',
            '/certificate sign portal-api',
            "/ip service set {$service} certificate=portal-api address={$portal}/32 port={$router->port} disabled=no",
            '# RADIUS: logins, accounting and speed changes',
            "/radius add address={$radius} secret={$router->radius_secret} src-address={$router->host} service=ppp,dhcp timeout=3s comment=\"ISP portal\"",
            '/radius incoming set accept=yes',
            '/ppp aaa set use-radius=yes accounting=yes interim-update=5m',
            '# Unpaid customers: RADIUS puts them in this list; they reach only DNS and the portal,',
            '# the payment pages, and web pages open the portal. If you have your own forward rules,',
            '# move these 4 above them.',
            ...array_map(fn (string $host) => "/ip firewall address-list add list=pay-sites address={$host} comment=\"ISP portal: unpaid\"", self::PAY_SITES),
            "/ip firewall filter add chain=forward src-address-list={$list} protocol=udp dst-port=53 action=accept comment=\"ISP portal: unpaid\"",
            "/ip firewall filter add chain=forward src-address-list={$list} dst-address={$portal} action=accept comment=\"ISP portal: unpaid\"",
            "/ip firewall filter add chain=forward src-address-list={$list} dst-address-list=pay-sites action=accept comment=\"ISP portal: unpaid\"",
            "/ip firewall filter add chain=forward src-address-list={$list} action=reject reject-with=icmp-admin-prohibited comment=\"ISP portal: unpaid\"",
            "/ip firewall nat add chain=dstnat src-address-list={$list} protocol=tcp dst-port=80 action=dst-nat to-addresses={$portal} to-ports=80 comment=\"ISP portal: unpaid\"",
        ]);
    }
}

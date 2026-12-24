<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Network\CheckRouter;
use App\Actions\Network\SaveRouter;
use App\Actions\Network\TestRouter;
use App\Enums\AuditAction;
use App\Enums\RouterApi;
use App\Enums\RouterConnection;
use App\Enums\SettingGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CheckRouterRequest;
use App\Http\Requests\Admin\SaveRouterRequest;
use App\Models\AuditLog;
use App\Models\Pop;
use App\Models\Router;
use App\Network\Drivers;
use App\Network\RouterError;
use App\Network\RouterSetup;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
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
    public function __construct(private readonly Settings $settings) {}

    public function index(Request $request): Response
    {
        $canManage = Gate::allows('manage-network');
        $settings = Gate::allows('view-settings') ? $this->settings->get(SettingGroup::Network) : null;
        $routers = Router::visibleTo($this->actor($request))->with('pop:id,name')->orderBy('name')->get();
        $checked = $routers->min('checked_at');

        return Inertia::render('admin/network/Index', [
            'routers' => $routers->map(fn (Router $router) => [
                'id' => $router->id,
                'name' => $router->name,
                'pop' => ['id' => $router->pop_id, 'name' => $router->pop->name],
                'connection' => ['value' => $router->connection->value, 'label' => $router->connection->label()],
                'host' => $router->host,
                'port' => $router->port,
                'api' => $router->api->value,
                'username' => $router->username,
                'verify_tls' => $router->verify_tls,
                'dns_servers' => $router->dns_servers,
                'status' => ['value' => $router->status->value, 'label' => $router->status->label(), 'tone' => $router->status->tone()],
                'problem' => $router->problem,
                'version' => $router->version,
                'model' => $router->model,
                'cpu_load' => $router->cpu_load,
                'sessions' => $router->sessions,
                'checked' => $router->checked_at?->diffForHumans(),
            ]),
            // The oldest check; they run every 30 seconds, so an old one means they stopped.
            'stale' => $checked !== null && $checked->lessThan(now()->subMinutes(5)) ? $checked->diffForHumans() : null,
            'pops' => Pop::options($this->actor($request)),
            'apis' => array_map(fn (RouterApi $api) => ['value' => $api->value, 'label' => $api->label(), 'port' => $api->defaultPort()], RouterApi::cases()),
            'connections' => array_map(fn (RouterConnection $way) => [
                'value' => $way->value,
                'label' => $way->label(),
                'hint' => $way->hint(),
                'missing' => $canManage || $settings !== null ? $way->missingSettings($this->settings->get(SettingGroup::Network)) : [],
            ], RouterConnection::cases()),
            'canManage' => $canManage,
            'settings' => $settings,
            'canManageSettings' => Gate::allows('manage-settings'),
        ]);
    }

    public function store(SaveRouterRequest $request, SaveRouter $save): RedirectResponse
    {
        $router = $save->handle($request->values());

        return $this->runCommands($router, __('Router :name added. Now run its commands.', ['name' => $router->name]));
    }

    public function update(SaveRouterRequest $request, Router $router, SaveRouter $save, CheckRouter $check, Drivers $drivers): RedirectResponse
    {
        $this->authorizeScope($request, $router);
        $save->handle($request->values(), $router, $request->boolean('new_certificate'));

        // The router still has the old settings, or must show its certificate again.
        if ($request->boolean('new_certificate') || $router->wasChanged(['connection', 'host', 'port', 'api', 'username', 'password'])) {
            return $this->runCommands($router, __('Router :name saved. Now run its commands again.', ['name' => $router->name]));
        }

        $problem = $this->pushDns($router, $drivers) ?? $check->handle($router);
        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Router :name saved.', ['name' => $router->name])]
            : ['type' => 'warning', 'message' => __('Router :name saved.', ['name' => $router->name]).' '.$problem]);

        return to_route('admin.network');
    }

    /** Sends newly saved DNS servers to the router; returns why it failed, or null. */
    private function pushDns(Router $router, Drivers $drivers): ?string
    {
        if ($router->dns_servers === null || ! $router->wasChanged('dns_servers')) {
            return null;
        }

        try {
            $drivers->for($router)->setDns($router, explode(',', $router->dns_servers));

            return null;
        } catch (RouterError $e) {
            return __('DNS servers were not sent (:error). Run the commands in Setup to send them.', ['error' => rtrim($e->getMessage(), '.')]);
        }
    }

    /** Opens the commands of the router just saved. */
    private function runCommands(Router $router, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
        Inertia::flash('router_commands', $router->id);

        return to_route('admin.network');
    }

    /**
     * The setup commands, with the router's password and secret in them. Sent only when
     * someone opens them, never with the page (browsers keep that), and logged.
     */
    public function setup(Request $request, Router $router, RouterSetup $setup): JsonResponse
    {
        $this->authorizeScope($request, $router);
        $missing = $router->connection->missingSettings($this->settings->get(SettingGroup::Network));

        if ($missing === []) {
            AuditLog::record(AuditAction::RouterCommandsViewed, $router, null, ['name' => $router->name]);
        }

        return response()->json([
            'missing' => $missing,
            'commands' => $missing === [] ? $setup->commands($router) : null,
            'server' => $setup->server($router),
            // Whether the code the commands print is still needed before a check can work.
            'needs_code' => match ($router->connection) {
                RouterConnection::Lan => false,
                RouterConnection::WireGuard => $router->wireguard_key === null,
                RouterConnection::PublicIp => $router->certificate === null && ! $router->verify_tls,
            },
        ])->header('Cache-Control', 'no-store');
    }

    public function check(CheckRouterRequest $request, Router $router, TestRouter $test): RedirectResponse
    {
        $this->authorizeScope($request, $router);
        $code = $request->validated('code');

        if ($code !== null && $router->connection === RouterConnection::WireGuard) {
            $router->forceFill(['wireguard_key' => $code])->save();
        }

        Inertia::flash('router_check', [
            'id' => $router->id,
            'checks' => $test->handle($router, $router->connection === RouterConnection::PublicIp ? $code : null),
        ]);

        return to_route('admin.network');
    }

    private function authorizeScope(Request $request, Router $router): void
    {
        // Staff outside the router's region may not touch it, even with the id.
        abort_unless(Router::visibleTo($this->actor($request))->whereKey($router->id)->exists(), 403);
    }
}

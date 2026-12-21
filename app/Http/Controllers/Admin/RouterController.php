<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Network\CheckRouter;
use App\Actions\Network\SaveRouter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRouterRequest;
use App\Models\Pop;
use App\Models\Router;
use App\Models\User;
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
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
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
                    'username' => $router->username,
                    'verify_tls' => $router->verify_tls,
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
            'canManage' => $canManage,
        ]);
    }

    public function store(SaveRouterRequest $request, SaveRouter $save, CheckRouter $check): RedirectResponse
    {
        $router = $save->handle($request->values());

        return $this->checked($router, $check, __('Router :name added.', ['name' => $router->name]));
    }

    public function update(SaveRouterRequest $request, Router $router, SaveRouter $save, CheckRouter $check): RedirectResponse
    {
        $this->authorizeScope($request, $router);
        $save->handle($request->values(), $router);

        return $this->checked($router, $check, __('Router :name saved.', ['name' => $router->name]));
    }

    public function check(Request $request, Router $router, CheckRouter $check): RedirectResponse
    {
        $this->authorizeScope($request, $router);

        return $this->checked($router, $check, null);
    }

    /** Checks the router now and says how it went. */
    private function checked(Router $router, CheckRouter $check, ?string $saved): RedirectResponse
    {
        $error = $check->handle($router);

        Inertia::flash('toast', $error === null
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
        abort_unless(Router::visibleTo($request->user())->whereKey($router->id)->exists(), 403);
    }

    /** RouterOS commands that let the portal and FreeRADIUS work with this router. */
    private function setup(Router $router): string
    {
        $radius = config('services.network.radius_address') ?: '<RADIUS server IP>';
        $portal = config('services.network.portal_address') ?: '<portal IP>';

        return implode("\n", [
            '# API user the portal signs in with (type the password you saved here)',
            '/user group add name=portal policy=read,write,api,rest-api',
            "/user add name={$router->username} group=portal address={$portal}/32 password=<password>",
            '# HTTPS for the REST API, reachable only from the portal',
            '/certificate add name=portal-api common-name=portal-api days-valid=3650',
            '/certificate sign portal-api',
            "/ip service set www-ssl certificate=portal-api address={$portal}/32 port={$router->port} disabled=no",
            '# RADIUS: logins, accounting and speed changes',
            "/radius add address={$radius} secret={$router->radius_secret} src-address={$router->host} service=ppp,dhcp timeout=3s comment=\"ISP portal\"",
            '/radius incoming set accept=yes',
            '/ppp aaa set use-radius=yes accounting=yes interim-update=5m',
        ]);
    }
}

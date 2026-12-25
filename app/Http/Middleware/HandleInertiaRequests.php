<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Support\Settings;
use App\Support\StaffVisit;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'company' => fn () => app(Settings::class)->brand(),
            'auth' => [
                'user' => $request->user('web')?->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at']),
                'role' => $request->user('web')?->role?->name,
                // area => none|view|manage; the menu hides what the user cannot open.
                // Display only: every route checks its own permission on the server.
                'access' => [
                    ...$request->user('web')?->role?->permissionMap() ?? [],
                    'wallets' => $request->user('web')?->can('view-wallets') ? 'view' : 'none',
                ],
            ],
            // The customer signed in to the portal, if any: their name for the sidebar, and whether it is staff visiting.
            'customer' => function () use ($request) {
                $customer = $request->user('customer');

                return $customer instanceof Customer ? ['name' => $customer->name, 'code' => $customer->code, 'visited' => StaffVisit::staff() !== null] : null;
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}

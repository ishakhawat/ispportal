<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff must turn on two-factor sign-in before they can use the admin console,
 * unless config auth.staff_two_factor is off (local development only).
 */
class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('auth.staff_two_factor') && ! $request->user('web')?->hasEnabledTwoFactorAuthentication()) {
            // The header asks in the background: no message each time.
            abort_if($request->expectsJson(), 403);

            Inertia::flash('toast', ['type' => 'warning', 'message' => __('Turn on two-factor sign-in to use the admin console.')]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}

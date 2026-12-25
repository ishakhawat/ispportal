<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Support\StaffVisit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Takes staff out of a customer's portal when their time is up or they may no longer be there. */
class EndStaffVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        if (! StaffVisit::isOn()) {
            return $next($request);
        }

        if (StaffVisit::mayGoOn($customer)) {
            // The customer's new password signs out their devices (auth.session, next), not visiting staff.
            $request->session()->forget('password_hash_customer');

            return $next($request);
        }

        $back = StaffVisit::staff()?->can('view', $customer) ? route('admin.customers.show', $customer) : route('dashboard');
        Auth::guard('customer')->logout();
        $request->session()->forget(StaffVisit::KEY);
        // A new session: a request still running would write the old one back, customer and all.
        $request->session()->regenerate(true);
        Inertia::flash('toast', ['type' => 'warning', 'message' => 'Your visit to the customer portal has ended.']);

        return Inertia::location($back);
    }
}

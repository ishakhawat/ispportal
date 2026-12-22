<?php

namespace App\Http\Controllers\Portal;

use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\ConnectionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\UpdateRouterLoginRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Support\OneTimeCode;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A PPPoE customer sets their own router username and password: the form is
 * checked, a code goes to their phone, and the change is saved with the code.
 * The password is never stored before then, not even in the session.
 */
class RouterLoginController extends Controller
{
    public function __construct(private OneTimeCode $codes) {}

    public function show(#[CurrentUser('customer')] Customer $customer): Response
    {
        return Inertia::render('portal/Router', [
            'connection' => [
                'pppoe' => $customer->connection_type === ConnectionType::Pppoe,
                'type' => $customer->connection_type->label(),
                'username' => $customer->pppoe_username,
                'mac' => $customer->mac_address,
            ],
            'ending' => substr($customer->phone, -4),
            'minutes' => OneTimeCode::MINUTES,
        ]);
    }

    public function code(UpdateRouterLoginRequest $request, #[CurrentUser('customer')] Customer $customer): RedirectResponse
    {
        $this->codes->send("router:{$customer->id}", $customer, 'username');

        return to_route('portal.router');
    }

    public function update(UpdateRouterLoginRequest $request, #[CurrentUser('customer')] Customer $customer, SyncRadiusLogin $radius): RedirectResponse
    {
        if (! $this->codes->check("router:{$customer->id}", $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => __('This code is wrong or has expired.')]);
        }

        DB::transaction(function () use ($request, $customer, $radius) {
            $before = ['pppoe_username' => $customer->pppoe_username];
            $customer->forceFill([
                'pppoe_username' => $request->string('username')->toString(),
                'pppoe_password' => $request->string('password')->toString(),
            ])->save();

            // A new username also ends the live session, so the router must dial in with the new login.
            $radius->handle($customer);
            AuditLog::record(AuditAction::RouterLoginChanged, $customer, $before, [
                'pppoe_username' => $customer->pppoe_username,
                'router_password' => '(changed)',
                'by' => 'the customer, in the portal',
            ]);
        });

        return to_route('portal.router');
    }
}

<?php

namespace App\Http\Controllers\Portal;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\UpdatePasswordRequest;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Support\OneTimeCode;
use App\Support\StaffVisit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * An optional password for My account, so signing in needs no SMS. Setting or
 * changing it always takes a code, so a phone left signed in is not enough.
 */
class PasswordController extends Controller
{
    public function __construct(private OneTimeCode $codes) {}

    public function show(#[CurrentUser('customer')] Customer $customer): Response
    {
        return Inertia::render('portal/Password', [
            'hasPassword' => $customer->password !== null,
            'ending' => substr($customer->phone, -4),
            'minutes' => OneTimeCode::MINUTES,
        ]);
    }

    public function code(UpdatePasswordRequest $request, #[CurrentUser('customer')] Customer $customer): RedirectResponse
    {
        $this->codes->send("password:{$customer->id}", $customer, 'password');

        return to_route('portal.password');
    }

    public function update(UpdatePasswordRequest $request, #[CurrentUser('customer')] Customer $customer): RedirectResponse
    {
        if (! $this->codes->check("password:{$customer->id}", $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => __('This code is wrong or has expired.')]);
        }

        DB::transaction(function () use ($request, $customer) {
            $customer->forceFill(['password' => $request->string('password')->toString()])->save();
            // People sign in with their number, so every connection on it gets the same password.
            Customer::query()->onPhone($customer->phone)->update(['password' => $customer->password]);

            AuditLog::record(AuditAction::AccountPasswordChanged, $customer, null, [
                'account_password' => '(changed)',
                'by' => StaffVisit::by(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password saved. You can use it the next time you sign in.')]);

        return to_route('portal.password');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Settings\UpdatePaymentMethod;
use App\Enums\PaymentGateway;
use App\Enums\PaymentMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdatePaymentMethodRequest;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentMethodController extends Controller
{
    public function index(): Response
    {
        $methods = collect(PaymentGateway::cases())->reject(fn (PaymentGateway $gateway) => $gateway === PaymentGateway::Wallet)->values()->map(function (PaymentGateway $gateway) {
            $method = PaymentMethod::for($gateway);

            return [
                'gateway' => $gateway->value,
                'label' => $gateway->label(),
                'description' => $gateway->description(),
                'online' => $gateway->isOnline(),
                'enabled' => $method->enabled,
                'mode' => $method->mode->value,
                'callback_url' => $gateway->callbackUrl(),
                // Only whether each credential is saved; the values never leave the server.
                'fields' => array_map(fn (array $field) => [
                    ...$field,
                    'is_set' => $method->hasCredential($field['key']),
                ], $gateway->credentialFields()),
            ];
        });

        return Inertia::render('admin/settings/PaymentMethods', [
            'methods' => $methods,
            'modes' => PaymentMode::options(),
            'canManage' => Gate::allows('manage-settings'),
        ]);
    }

    public function update(UpdatePaymentMethodRequest $request, PaymentGateway $gateway, UpdatePaymentMethod $update): RedirectResponse
    {
        abort_if($gateway === PaymentGateway::Wallet, 404);
        $update->handle($gateway, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':method saved.', ['method' => $gateway->label()])]);

        return to_route('admin.settings.payment-methods.index');
    }
}

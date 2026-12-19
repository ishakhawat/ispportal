<?php

namespace App\Actions\Settings;

use App\Enums\AuditAction;
use App\Enums\PaymentGateway;
use App\Models\AuditLog;
use App\Models\PaymentMethod;

class UpdatePaymentMethod
{
    /**
     * Blank credential fields keep the saved value, so secrets never need to be
     * sent back to the browser to be kept.
     *
     * @param  array<string, mixed>  $data  validated: enabled, mode, credentials
     */
    public function handle(PaymentGateway $gateway, array $data): PaymentMethod
    {
        $method = PaymentMethod::for($gateway);
        $before = ['enabled' => $method->enabled, 'mode' => $method->mode->value];

        $credentials = $method->credentials ?? [];
        $changed = [];

        foreach ($data['credentials'] ?? [] as $key => $value) {
            if (filled($value) && trim((string) $value) !== ($credentials[$key] ?? null)) {
                $credentials[$key] = trim((string) $value);
                $changed[$key] = __('(changed)');
            }
        }

        $method->fill([
            'enabled' => filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN),
            'mode' => $data['mode'] ?? $method->mode,
            'credentials' => $credentials,
        ])->save();

        $after = ['enabled' => $method->enabled, 'mode' => $method->mode->value];
        $diff = array_diff_assoc($after, $before);

        if ($diff !== [] || $changed !== []) {
            AuditLog::record(
                AuditAction::PaymentMethodUpdated,
                $method,
                array_intersect_key($before, $diff),
                [...$diff, ...$changed],
            );
        }

        return $method;
    }
}

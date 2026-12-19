<?php

namespace App\Http\Requests\Admin;

use App\Enums\PaymentGateway;
use App\Enums\PaymentMode;
use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePaymentMethodRequest extends FormRequest
{
    public function gateway(): PaymentGateway
    {
        $gateway = $this->route('gateway');

        return $gateway instanceof PaymentGateway ? $gateway : PaymentGateway::from((string) $gateway);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $keys = array_column($this->gateway()->credentialFields(), 'key');

        return [
            'enabled' => ['required', 'boolean'],
            'mode' => [Rule::requiredIf($this->gateway()->isOnline()), Rule::enum(PaymentMode::class)],
            'credentials' => ['nullable', 'array:'.implode(',', $keys)],
            'credentials.*' => ['nullable', 'string', 'max:8192'],
        ];
    }

    /**
     * An online method can only be switched on once every credential is saved.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->boolean('enabled')) {
                return;
            }

            $method = PaymentMethod::for($this->gateway());

            foreach ($this->gateway()->credentialFields() as $field) {
                if (blank($this->input("credentials.{$field['key']}")) && ! $method->hasCredential($field['key'])) {
                    $validator->errors()->add("credentials.{$field['key']}", __(':field is needed to switch this on.', ['field' => $field['label']]));
                }
            }
        }];
    }
}

<?php

namespace App\Http\Requests\Portal;

use App\Models\Customer;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * A customer choosing their My account password. The same rules check the form
 * before the SMS code is sent and again with the code.
 */
class UpdatePasswordRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(#[CurrentUser('customer')] Customer $customer): array
    {
        return [
            'password' => [
                'bail',
                ...UpdateRouterLoginRequest::PASSWORD_RULES,
                // Technicians and anyone who can open the router's page may know that one.
                function (string $attribute, string $value, Closure $fail) use ($customer) {
                    if (Customer::query()->onPhone($customer->phone)->get()->contains('pppoe_password', $value)) {
                        $fail(__('Use a different password from your router login.'));
                    }
                },
                // One easy password tried on many numbers gets past the limit per number.
                ...(app()->isProduction() ? [Password::min(8)->uncompromised()] : []),
            ],
            'code' => [$this->isMethod('put') ? 'required' : 'exclude', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.regex' => __('Use at least one letter and one number, without spaces.'),
            'code.digits' => __('The code has 6 digits.'),
        ];
    }

    public function attributes(): array
    {
        return ['password' => __('password')];
    }
}

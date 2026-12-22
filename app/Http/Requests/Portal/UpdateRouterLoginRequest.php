<?php

namespace App\Http\Requests\Portal;

use App\Enums\ConnectionType;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A PPPoE customer choosing their own router username and password. The same
 * rules check the form before the SMS code is sent and again with the code.
 */
class UpdateRouterLoginRequest extends FormRequest
{
    /** @var list<string> also for the My account password */
    public const PASSWORD_RULES = ['required', 'string', 'min:8', 'max:32', SaveCustomerRequest::PASSWORD, 'regex:/[A-Za-z]/', 'regex:/\d/'];

    public function authorize(): bool
    {
        $customer = $this->user('customer');

        return $customer instanceof Customer && $customer->connection_type === ConnectionType::Pppoe;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['username' => strtolower(trim((string) $this->input('username')))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', SaveCustomerRequest::USERNAME, Rule::unique('customers', 'pppoe_username')->ignore($this->user('customer'))],
            'password' => [...self::PASSWORD_RULES, 'different:username'],
            'code' => [$this->isMethod('put') ? 'required' : 'exclude', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.regex' => __('Use 3–32 small letters, digits, dots, dashes or underscores, starting with a letter or digit.'),
            'username.unique' => __('Someone already uses this username. Try another.'),
            'password.regex' => __('Use at least one letter and one number, without spaces.'),
            'password.different' => __('The password must not be the same as the username.'),
            'code.digits' => __('The code has 6 digits.'),
        ];
    }

    public function attributes(): array
    {
        return ['username' => __('username'), 'password' => __('password')];
    }
}

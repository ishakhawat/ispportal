<?php

namespace App\Http\Requests\Portal;

use App\Enums\ConnectionType;
use App\Http\Requests\Admin\SaveCustomerRequest;
use App\Models\Customer;
use App\Support\StaffVisit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A PPPoE customer choosing their own router password; only staff change the
 * username. The same rules check the form before the SMS code is sent and again
 * with the code.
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

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => [...self::PASSWORD_RULES, Rule::notIn([$this->user('customer')?->pppoe_username])],
            'code' => [$this->isMethod('put') && ! StaffVisit::staff() ? 'required' : 'exclude', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.regex' => __('Use at least one letter and one number, without spaces.'),
            'password.not_in' => __('The password must not be the same as the username.'),
            'code.digits' => __('The code has 6 digits.'),
        ];
    }

    public function attributes(): array
    {
        return ['password' => __('password')];
    }
}

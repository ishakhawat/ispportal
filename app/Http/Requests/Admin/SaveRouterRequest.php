<?php

namespace App\Http\Requests\Admin;

use App\Models\Pop;
use App\Models\Router;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Add or edit a router. A blank password keeps the saved one.
 */
class SaveRouterRequest extends FormRequest
{
    /** Address ranges a management VPN uses; the portal never reaches routers anywhere else. */
    private const VPN_RANGES = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'];

    protected function prepareForValidation(): void
    {
        $this->merge(['host' => trim((string) $this->input('host'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Router|null $router */
        $router = $this->route('router');

        return [
            'pop_id' => ['required', Rule::in(Pop::visibleTo($this->user())->pluck('id'))],
            'name' => ['required', 'string', 'max:60'],
            'host' => ['required', 'ipv4', Rule::unique('routers')->ignore($router),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! IpUtils::checkIp((string) $value, self::VPN_RANGES)) {
                        $fail(__('Use the router\'s address on the management VPN, a private address such as 10.0.1.1.'));
                    }
                }],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]{1,64}$/'],
            'password' => [$router ? 'nullable' : 'required', 'string', 'max:128'],
            'verify_tls' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'host.ipv4' => __('Use the router\'s address on the management VPN, a private address such as 10.0.1.1.'),
            'host.unique' => __('Another router already has this address.'),
            'username.regex' => __('Letters, digits, dots, dashes and underscores only.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return collect($this->validated())
            ->reject(fn ($value, string $key) => $key === 'password' && blank($value))
            ->all();
    }
}

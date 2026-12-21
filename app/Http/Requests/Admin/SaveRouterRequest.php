<?php

namespace App\Http\Requests\Admin;

use App\Enums\RouterApi;
use App\Models\Pop;
use App\Models\Router;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Add or edit a router. A blank password keeps the saved one; blank DNS servers
 * leave the router's own DNS setting alone.
 */
class SaveRouterRequest extends FormRequest
{
    /** Address ranges a management VPN uses; the portal never reaches routers anywhere else. */
    private const VPN_RANGES = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'];

    protected function prepareForValidation(): void
    {
        // "1.1.1.1, 8.8.8.8" or "1.1.1.1 8.8.8.8" → "1.1.1.1,8.8.8.8"
        $dns = preg_split('/[\s,]+/', (string) $this->input('dns_servers'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $this->merge([
            'host' => trim((string) $this->input('host')),
            'dns_servers' => $dns === [] ? null : implode(',', $dns),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Router|null $router */
        $router = $this->route('router');

        return [
            'pop_id' => ['required', Rule::in(Pop::visibleTo($this->user('web'))->pluck('id'))],
            'name' => ['required', 'string', 'max:60'],
            'host' => ['required', 'ipv4', Rule::unique('routers')->ignore($router),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! IpUtils::checkIp((string) $value, self::VPN_RANGES)) {
                        $fail(__('Use the router\'s address on the management VPN, a private address such as 10.0.1.1.'));
                    }
                }],
            'api' => ['required', Rule::enum(RouterApi::class)],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]{1,64}$/'],
            'password' => [$router ? 'nullable' : 'required', 'string', 'max:128'],
            'verify_tls' => ['boolean'],
            'dns_servers' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                $servers = explode(',', (string) $value);

                if (count($servers) > 2 || in_array(false, array_map(fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4), $servers), true)) {
                    $fail(__('Up to two IPv4 addresses, such as 1.1.1.1, 8.8.8.8.'));
                }
            }],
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

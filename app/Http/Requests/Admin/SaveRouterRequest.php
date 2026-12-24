<?php

namespace App\Http\Requests\Admin;

use App\Enums\RouterApi;
use App\Enums\RouterConnection;
use App\Enums\SettingGroup;
use App\Models\Pop;
use App\Models\Router;
use App\Support\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Add or edit a router. A blank password keeps the saved one, or lets the portal make
 * one for a new router; blank DNS servers leave the router's own DNS setting alone.
 */
class SaveRouterRequest extends FormRequest
{
    public const PRIVATE_RANGES = ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'];

    /** @var array<string, mixed> this server's addresses */
    private array $network;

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
    public function rules(Settings $settings): array
    {
        $this->network = $settings->get(SettingGroup::Network);
        /** @var Router|null $router */
        $router = $this->route('router');

        return [
            'pop_id' => ['required', Rule::in(Pop::visibleTo($this->user('web'))->pluck('id'))],
            'name' => ['required', 'string', 'max:60'],
            'connection' => ['required', Rule::enum(RouterConnection::class), $this->connectionReady(...)],
            // Over WireGuard the portal picks the address.
            'host' => ['exclude_if:connection,wireguard', 'required', 'ipv4', Rule::unique('routers')->ignore($router), $this->hostFits(...)],
            'api' => ['required', Rule::enum(RouterApi::class)],
            'port' => ['required', 'integer', 'between:1,65535'],
            // The setup commands limit this user to the portal, which would lock staff out of their own.
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]{1,64}$/', 'not_regex:/^admin$/i'],
            'password' => ['nullable', 'string', 'regex:/^[\x20-\x7E]+$/', 'max:128'],
            'verify_tls' => ['boolean'],
            'new_certificate' => ['boolean'],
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
            'host.unique' => __('Another router already has this address.'),
            'username.regex' => __('Letters, digits, dots, dashes and underscores only.'),
            'username.not_regex' => __('Use a user of its own for the portal, such as portal. The setup commands limit this user to the portal.'),
            'password.regex' => __('Letters, digits and signs of the English keyboard only.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return collect($this->validated())
            ->except('new_certificate')
            ->reject(fn ($value, string $key) => $key === 'password' && blank($value))
            ->all();
    }

    /** WireGuard and public IP need the server's addresses first, and WireGuard needs v7. */
    private function connectionReady(string $attribute, mixed $value, Closure $fail): void
    {
        $connection = RouterConnection::tryFrom((string) $value);
        $missing = $connection?->missingSettings($this->network) ?? [];

        if ($connection === RouterConnection::WireGuard && $this->input('api') !== RouterApi::Rest->value) {
            $fail(__('WireGuard needs RouterOS 7. Update the router, or choose another way.'));
        } elseif ($connection !== RouterConnection::Lan && $missing !== []) {
            $fail(__('Fill in :settings in Network settings first.', ['settings' => implode(', ', $missing)]));
        }
    }

    /** A private address on the same network; over the internet a public one, which also keeps the portal away from its own network. */
    private function hostFits(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->input('connection') === RouterConnection::PublicIp->value) {
            if (! filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) || $value === $this->network['public_address']) {
                $fail(__('Use the router\'s own public IP.'));
            }
        } elseif (! IpUtils::checkIp((string) $value, self::PRIVATE_RANGES)) {
            $fail(__('Use the router\'s private address, such as 10.0.1.1.'));
        }
    }
}

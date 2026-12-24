<?php

namespace App\Http\Requests\Admin;

use App\Enums\RouterConnection;
use App\Enums\SettingGroup;
use App\Models\Router;
use App\Support\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Check a router now. `code` is what its setup commands printed: its WireGuard public
 * key, or the fingerprint of its certificate over a public IP.
 */
class CheckRouterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $code = trim((string) $this->input('code'));

        $this->merge(['code' => match (true) {
            $code === '' => null,
            $this->router()->connection === RouterConnection::PublicIp => strtolower(str_replace(':', '', $code)),
            default => $code,
        }]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(Settings $settings): array
    {
        return ['code' => match ($this->router()->connection) {
            RouterConnection::Lan => ['exclude'],
            RouterConnection::WireGuard => ['nullable', 'string', 'regex:~^[A-Za-z0-9+/]{43}=$~', Rule::notIn([$settings->get(SettingGroup::Network)['wireguard_public_key']]), Rule::unique('routers', 'wireguard_key')->ignore($this->router())],
            RouterConnection::PublicIp => ['nullable', 'string', 'regex:/^[0-9a-f]{64}$/'],
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('This is not the code the router printed. Copy the whole last line.'),
            'code.unique' => __('Another router already uses this key. Run the commands on this router and copy its own.'),
            'code.not_in' => __('This is the key of the server. Copy the one the router printed.'),
        ];
    }

    private function router(): Router
    {
        /** @var Router */
        return $this->route('router');
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Actions\Billing\IssueInvoice;
use App\Enums\BillingCycle;
use App\Enums\Country;
use App\Enums\Currency;
use App\Enums\RouterConnection;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Enums\SmsProvider;
use App\Models\Router;
use App\Support\Money;
use App\Support\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\RequiredIf;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Validates one settings screen and turns its fields into the stored form
 * (money in paisa, rates in basis points, real booleans).
 */
class UpdateSettingsRequest extends FormRequest
{
    /** Two decimal places at most, no sign, no thousands separators. */
    private const AMOUNT = 'regex:/^\d{1,9}(\.\d{1,2})?$/';

    public function group(): SettingGroup
    {
        $group = $this->route('group');

        return $group instanceof SettingGroup ? $group : SettingGroup::from((string) $group);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('invoice_prefix')) {
            $this->merge(['invoice_prefix' => strtoupper(trim((string) $this->input('invoice_prefix')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(Settings $settings): array
    {
        $sms = $settings->get(SettingGroup::Sms);
        $sendsSms = $this->input('provider') !== SmsProvider::Log->value;

        return match ($this->group()) {
            SettingGroup::Company => [
                'name' => ['required', 'string', 'max:120'],
                'legal_name' => ['nullable', 'string', 'max:160'],
                'address' => ['nullable', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{6,20}$/'],
                'email' => ['nullable', 'email', 'max:255'],
                'website' => ['nullable', 'url:https,http', 'max:255'],
                'licence_no' => ['nullable', 'string', 'max:60'],
            ],
            SettingGroup::Region => [
                'country' => ['required', Rule::enum(Country::class)],
                'currency' => ['required', Rule::enum(Currency::class)],
                'timezone' => ['required', 'timezone:all'],
                'locale' => ['required', Rule::in(['en', 'bn'])],
            ],
            SettingGroup::Billing => [
                'cycle' => ['required', Rule::enum(BillingCycle::class)],
                'billing_day' => ['nullable', 'required_if:cycle,'.BillingCycle::FixedDay->value, 'integer', 'between:1,28'],
                'grace_days' => ['required', 'integer', 'between:0,30'],
                // The bill exists only from DAYS_BEFORE, so an earlier reminder would come with it.
                'reminder_days' => ['required', 'integer', 'between:0,'.(IssueInvoice::DAYS_BEFORE - 1)],
                'late_fee' => ['required', self::AMOUNT],
                'reconnection_fee' => ['required', self::AMOUNT],
                'prorate_upgrades' => ['required', 'boolean'],
            ],
            SettingGroup::Tax => [
                'vat_enabled' => ['required', 'boolean'],
                'vat_rate' => ['required', self::AMOUNT, 'numeric', 'max:100', Rule::when($this->boolean('vat_enabled'), 'gt:0')],
                'prices_include_vat' => ['required', 'boolean'],
                'vat_registration_no' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/'],
                'invoice_prefix' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,10}$/'],
                'invoice_footer' => ['nullable', 'string', 'max:500'],
            ],
            SettingGroup::Sms => [
                'provider' => ['required', Rule::enum(SmsProvider::class)],
                // A saved key belongs to the saved provider: never sent to another one.
                'api_key' => [Rule::requiredIf($sendsSms && (blank($sms['api_key']) || $this->input('provider') !== $sms['provider'])), 'nullable', 'string', 'max:255'],
                'sender_id' => [Rule::requiredIf($sendsSms), 'nullable', 'string', 'max:20'],
                'events' => ['required', 'array:'.implode(',', array_column(SmsEvent::cases(), 'value'))],
                // Every message is required, so a partial form can never drop one.
                ...collect(SmsEvent::cases())->flatMap(fn (SmsEvent $event) => [
                    "events.{$event->value}.enabled" => ['required', 'boolean'],
                    "events.{$event->value}.template" => ['required', 'string', 'max:480', $this->placeholders($event)],
                ])->all(),
            ],
            SettingGroup::Network => [
                'portal_address' => [$this->neededBy(RouterConnection::Lan), 'nullable', 'ipv4', Rule::unique('routers', 'host'), $this->privateAddress(...)],
                'radius_address' => ['nullable', 'ipv4', Rule::unique('routers', 'host'), $this->privateAddress(...)],
                'public_address' => [$this->neededBy(RouterConnection::WireGuard, RouterConnection::PublicIp), 'nullable', 'ipv4', Rule::unique('routers', 'host'), function (string $attribute, mixed $value, Closure $fail) {
                    if (! filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                        $fail(__('Use the server\'s public IP, the one the internet sees.'));
                    }
                }],
                'wireguard_address' => [$this->neededBy(RouterConnection::WireGuard), 'nullable', 'string', $this->tunnelNetwork(...)],
                'wireguard_port' => ['required', 'integer', 'between:1,65535'],
                'wireguard_public_key' => [$this->neededBy(RouterConnection::WireGuard), 'nullable', 'string', 'regex:~^[A-Za-z0-9+/]{43}=$~', Rule::unique('routers', 'wireguard_key')],
            ],
        };
    }

    private function privateAddress(string $attribute, mixed $value, Closure $fail): void
    {
        if (! IpUtils::checkIp((string) $value, SaveRouterRequest::PRIVATE_RANGES)) {
            $fail(__('Use the server\'s private address, such as 10.0.0.5.'));
        }
    }

    /** The server's own address in the tunnel network, with the size: 10.99.0.1/24. Routers already in the tunnel must still fit. */
    private function tunnelNetwork(string $attribute, mixed $value, Closure $fail): void
    {
        [$address, $prefix] = explode('/', (string) $value, 2) + [1 => ''];

        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || ! preg_match('/^(1[6-9]|2\d|30)$/', $prefix) || ! IpUtils::checkIp($address, SaveRouterRequest::PRIVATE_RANGES)) {
            $fail(__('Use a private address and a size from /16 to /30, such as 10.99.0.1/24.'));

            return;
        }

        $size = 2 ** (32 - (int) $prefix);
        $place = ip2long($address) % $size;
        $hosts = $this->tunnelHosts();

        if ($place === 0 || $place === $size - 1) {
            $fail(__('The first and last address of a network cannot be used. Try the next one, such as 10.99.0.1/24.'));
        } elseif (in_array($address, $hosts, true)) {
            $fail(__('A router already has this address.'));
        } elseif (array_filter($hosts, fn (string $host) => ! IpUtils::checkIp($host, "{$address}/{$prefix}"))) {
            $fail(__('Your WireGuard routers have addresses outside this network. Choose one that holds them all.'));
        }
    }

    /** Required while a router connects in one of these ways. */
    private function neededBy(RouterConnection ...$ways): RequiredIf
    {
        return Rule::requiredIf(fn () => Router::query()->whereIn('connection', $ways)->exists());
    }

    /** @return list<string> */
    private function tunnelHosts(): array
    {
        return array_values(Router::query()->where('connection', RouterConnection::WireGuard)->pluck('host')->all());
    }

    /** Refuses a word nothing fills in, as customers would get it as typed, and a sign-in message without its code. */
    private function placeholders(SmsEvent $event): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($event) {
            preg_match_all('/\{([^{}]*)\}/', (string) $value, $used);

            if ($unknown = array_diff($used[1], $event->placeholders())) {
                $fail(__(':word does not work in this message.', ['word' => '{'.reset($unknown).'}']));
            } elseif ($event === SmsEvent::LoginCode && ! in_array('code', $used[1], true)) {
                $fail(__('Add {code}. Without it customers cannot sign in.'));
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'late_fee.regex' => __('Enter an amount like 100 or 99.50.'),
            'reconnection_fee.regex' => __('Enter an amount like 100 or 99.50.'),
            'vat_rate.regex' => __('Enter a rate like 15 or 7.5.'),
            'vat_rate.gt' => __('Enter a rate above 0, or turn VAT off.'),
            'invoice_prefix.regex' => __('Use 1 to 10 letters, numbers or dashes.'),
            'api_key.required' => __('Enter the API key of this provider.'),
            'sender_id.required' => __('Enter the sender ID your provider approved.'),
            'events.*.template.required' => __('Write a message.'),
            'portal_address.unique' => __('This is the address of a router. Enter the server\'s own.'),
            'radius_address.unique' => __('This is the address of a router. Enter the server\'s own.'),
            'public_address.unique' => __('This is the address of a router. Enter the server\'s own.'),
            'portal_address.required' => __('Your routers on the same network need this address.'),
            'public_address.required' => __('Your WireGuard or public IP routers need this address.'),
            'wireguard_public_key.required' => __('Your WireGuard routers need this key.'),
            'wireguard_address.required' => __('Your WireGuard routers need this address.'),
            'wireguard_public_key.regex' => __('This is not a WireGuard key. It has 44 characters and ends with =.'),
            'wireguard_public_key.unique' => __('This is the key of a router. Enter the server\'s own.'),
            'phone.regex' => __('Enter a phone number with digits only, e.g. +880 1711 000000.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->group() !== SettingGroup::Region || $validator->errors()->isNotEmpty()) {
                return;
            }

            if (! in_array($this->input('timezone'), Country::from($this->input('country'))->timezones(), true)) {
                $validator->errors()->add('timezone', __('Choose a time zone in the selected country.'));
            }
        }];
    }

    /**
     * The validated fields as they are stored.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = $this->validated();

        return match ($this->group()) {
            SettingGroup::Billing => [
                ...$values,
                'billing_day' => isset($values['billing_day']) ? (int) $values['billing_day'] : null,
                'grace_days' => (int) $values['grace_days'],
                'reminder_days' => (int) $values['reminder_days'],
                'late_fee' => Money::toMinor($values['late_fee']),
                'reconnection_fee' => Money::toMinor($values['reconnection_fee']),
                'prorate_upgrades' => $this->boolean('prorate_upgrades'),
            ],
            SettingGroup::Tax => [
                ...$values,
                'vat_enabled' => $this->boolean('vat_enabled'),
                'vat_rate' => Money::toMinor($values['vat_rate']),
                'prices_include_vat' => $this->boolean('prices_include_vat'),
            ],
            SettingGroup::Sms => [
                ...collect($values)->except(filled($values['api_key'] ?? null) ? [] : ['api_key'])->all(),
                'events' => collect(SmsEvent::cases())->mapWithKeys(fn (SmsEvent $event) => [$event->value => [
                    'enabled' => $this->boolean("events.{$event->value}.enabled"),
                    'template' => $this->string("events.{$event->value}.template")->toString(),
                ]])->all(),
            ],
            SettingGroup::Network => [...$values, 'wireguard_port' => (int) $values['wireguard_port']],
            default => $values,
        };
    }
}

<?php

namespace App\Http\Requests\Admin;

use App\Enums\BillingCycle;
use App\Enums\Country;
use App\Enums\Currency;
use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Enums\SmsProvider;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
    public function rules(): array
    {
        return match ($this->group()) {
            SettingGroup::Company => [
                'name' => ['required', 'string', 'max:120'],
                'legal_name' => ['nullable', 'string', 'max:160'],
                'address' => ['nullable', 'string', 'max:255'],
                'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{6,20}$/'],
                'email' => ['nullable', 'email', 'max:255'],
                'website' => ['nullable', 'url:https,http', 'max:255'],
                'licence_no' => ['nullable', 'string', 'max:60'],
                // `image` checks the file's content, not its name; SVG is not accepted.
                'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000'],
                'remove_logo' => ['nullable', 'boolean'],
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
                'reminder_days' => ['required', 'integer', 'between:0,10'],
                'late_fee' => ['required', self::AMOUNT],
                'reconnection_fee' => ['required', self::AMOUNT],
                'prorate_upgrades' => ['required', 'boolean'],
            ],
            SettingGroup::Tax => [
                'vat_enabled' => ['required', 'boolean'],
                'vat_rate' => ['required', self::AMOUNT, 'numeric', 'max:100'],
                'prices_include_vat' => ['required', 'boolean'],
                'vat_registration_no' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/'],
                'invoice_prefix' => ['required', 'string', 'regex:/^[A-Z0-9-]{1,10}$/'],
                'invoice_footer' => ['nullable', 'string', 'max:500'],
            ],
            SettingGroup::Sms => [
                'provider' => ['required', Rule::enum(SmsProvider::class)],
                'api_key' => ['nullable', 'string', 'max:255'],
                'sender_id' => ['nullable', 'string', 'max:20'],
                'events' => ['required', 'array:'.implode(',', array_column(SmsEvent::cases(), 'value'))],
                // Every message is required, so a partial form can never drop one.
                ...collect(SmsEvent::cases())->flatMap(fn (SmsEvent $event) => [
                    "events.{$event->value}.enabled" => ['required', 'boolean'],
                    "events.{$event->value}.template" => ['required', 'string', 'max:480'],
                ])->all(),
            ],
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
            'invoice_prefix.regex' => __('Use 1 to 10 letters, numbers or dashes.'),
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
     * The validated fields as they are stored. Logo fields are handled by the controller.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = collect($this->validated())->except(['logo', 'remove_logo'])->all();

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
            default => $values,
        };
    }
}

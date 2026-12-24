<?php

namespace App\Enums;

/**
 * The settings screens that store their values in the `settings` table. Network is a
 * popup on the Network & bandwidth page.
 * Payment methods have their own table.
 */
enum SettingGroup: string
{
    case Company = 'company';
    case Region = 'region';
    case Billing = 'billing';
    case Tax = 'tax';
    case Sms = 'sms';
    case Network = 'network';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Company',
            self::Region => 'Country & currency',
            self::Billing => 'Billing rules',
            self::Tax => 'Tax & invoices',
            self::Sms => 'SMS & notifications',
            self::Network => 'Network settings',
        };
    }

    /**
     * Values used until an admin saves the screen. Money and rates are whole
     * minor units: paisa, and basis points (1250 = 12.5%).
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return match ($this) {
            self::Company => [
                'name' => config('app.name'),
                'legal_name' => null,
                'address' => null,
                'phone' => null,
                'email' => null,
                'website' => null,
                'licence_no' => null,
                'logo_path' => null,
            ],
            self::Region => [
                'country' => Country::Bangladesh->value,
                'currency' => Currency::Bdt->value,
                'timezone' => 'Asia/Dhaka',
                'locale' => 'en',
            ],
            self::Billing => [
                'cycle' => BillingCycle::FixedDay->value,
                'billing_day' => 1,
                'grace_days' => 5,
                'reminder_days' => 2,
                'late_fee' => 0,
                'reconnection_fee' => 0,
                'prorate_upgrades' => true,
            ],
            self::Tax => [
                'vat_enabled' => false,
                'vat_rate' => 0,
                'prices_include_vat' => true,
                'vat_registration_no' => null,
                'invoice_prefix' => 'INV',
                'invoice_footer' => null,
            ],
            self::Sms => [
                'provider' => SmsProvider::Log->value,
                'api_key' => null,
                'sender_id' => null,
                'events' => SmsEvent::defaults(),
            ],
            // This server's addresses, which the setup commands of each router need.
            self::Network => [
                'portal_address' => null,
                'radius_address' => null,
                'public_address' => null,
                'wireguard_address' => null,
                'wireguard_port' => 51820,
                'wireguard_public_key' => null,
            ],
        };
    }

    /**
     * Keys that hold secrets: never sent to the browser or written to the activity log.
     *
     * @return list<string>
     */
    public function secretKeys(): array
    {
        return $this === self::Sms ? ['api_key'] : [];
    }
}

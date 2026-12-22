<?php

namespace App\Enums;

/**
 * Ways customers pay. Credentials are stored encrypted in payment_methods.
 */
enum PaymentGateway: string
{
    case Bkash = 'bkash';
    case Nagad = 'nagad';
    case SslCommerz = 'sslcommerz';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Bkash => 'bKash',
            self::Nagad => 'Nagad',
            self::SslCommerz => __('Cards (SSLCommerz)'),
            self::Cash => __('Cash'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Bkash => 'bKash tokenized checkout.',
            self::Nagad => 'Nagad online payment.',
            self::SslCommerz => 'Visa, Mastercard, Amex and other wallets through SSLCommerz.',
            self::Cash => 'Collected by staff and recorded in the admin console.',
        };
    }

    public function isOnline(): bool
    {
        return $this !== self::Cash;
    }

    /**
     * The fields the gateway gives a merchant. All are treated as secrets.
     *
     * @return list<array{key: string, label: string, multiline: bool}>
     */
    public function credentialFields(): array
    {
        $field = fn (string $key, string $label, bool $multiline = false) => compact('key', 'label', 'multiline');

        return match ($this) {
            self::Bkash => [
                $field('app_key', 'App key'),
                $field('app_secret', 'App secret'),
                $field('username', 'Username'),
                $field('password', 'Password'),
            ],
            self::Nagad => [
                $field('merchant_id', 'Merchant ID'),
                $field('merchant_private_key', 'Merchant private key', true),
                $field('nagad_public_key', 'Nagad public key', true),
            ],
            self::SslCommerz => [
                $field('store_id', 'Store ID'),
                $field('store_password', 'Store password'),
            ],
            self::Cash => [],
        };
    }

    /**
     * Where the gateway sends payment results (for a merchant panel that asks).
     */
    public function callbackUrl(): ?string
    {
        return $this->isOnline() ? url("/payments/{$this->value}/callback") : null;
    }
}

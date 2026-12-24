<?php

namespace App\Models;

use App\Enums\PaymentGateway;
use App\Enums\PaymentMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property PaymentGateway $gateway
 * @property bool $enabled
 * @property PaymentMode $mode
 * @property array<string, string>|null $credentials
 * @property-read string $name
 */
#[Fillable(['gateway', 'enabled', 'mode', 'credentials'])]
#[Hidden(['credentials'])]
class PaymentMethod extends Model
{
    protected $attributes = [
        'enabled' => false,
        'mode' => 'sandbox',
    ];

    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'enabled' => 'boolean',
            'mode' => PaymentMode::class,
            'credentials' => 'encrypted:array',
        ];
    }

    /** Until it is saved, only cash is on: it needs no setup. */
    public static function for(PaymentGateway $gateway): self
    {
        return self::firstOrNew(['gateway' => $gateway], ['enabled' => $gateway === PaymentGateway::Cash]);
    }

    public function hasCredential(string $key): bool
    {
        return filled($this->credentials[$key] ?? null);
    }

    /**
     * Shown as the subject in the activity log.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => $this->gateway->label());
    }
}

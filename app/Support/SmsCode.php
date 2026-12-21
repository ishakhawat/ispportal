<?php

namespace App\Support;

use App\Actions\Sms\SendSms;
use App\Enums\SmsEvent;
use App\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Six-digit codes sent by SMS to prove a customer holds the phone on their
 * account. A code lasts 5 minutes and is gone after 5 wrong guesses; one key
 * gets at most 3 codes in 15 minutes.
 */
class SmsCode
{
    public const MINUTES = 5;

    private const GUESSES = 5;

    private const SENDS = 3;

    public function __construct(private SendSms $sms) {}

    /**
     * @param  string  $key  what the code is for and whose, e.g. "login:1711000000"
     * @param  Customer|null  $to  null when nobody has this phone: nothing is sent, but the limit still counts
     * @param  string  $field  the form field a "too many codes" error is shown on
     */
    public function send(string $key, ?Customer $to, string $field): void
    {
        $limit = "sms-code-sends:{$key}";

        if (RateLimiter::tooManyAttempts($limit, self::SENDS)) {
            throw ValidationException::withMessages([$field => __('Too many codes asked for. Try again in :minutes minutes.', [
                'minutes' => max(1, (int) ceil(RateLimiter::availableIn($limit) / 60)),
            ])]);
        }

        RateLimiter::hit($limit, 15 * 60);
        Cache::forget("sms-code:{$key}");

        if (! $to) {
            return;
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(self::MINUTES);
        Cache::put("sms-code:{$key}", ['hash' => Hash::make($code), 'guesses' => 0, 'expires' => $expires->getTimestamp()], $expires);

        $this->sms->handle($to, SmsEvent::LoginCode, ['code' => $code]);
    }

    /** True once for the right code. A used, expired or too-often-guessed code is gone. */
    public function check(string $key, string $code): bool
    {
        /** @var array{hash: string, guesses: int, expires: int}|null $stored */
        $stored = Cache::get("sms-code:{$key}");

        if (! $stored) {
            return false;
        }

        if (Hash::check($code, $stored['hash'])) {
            Cache::forget("sms-code:{$key}");

            return true;
        }

        $stored['guesses']++;
        $stored['guesses'] >= self::GUESSES
            ? Cache::forget("sms-code:{$key}")
            : Cache::put("sms-code:{$key}", $stored, now()->setTimestamp($stored['expires']));

        return false;
    }
}

<?php

namespace App\Jobs;

use App\Enums\SettingGroup;
use App\Enums\SmsProvider;
use App\Models\Customer;
use App\Support\Settings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Hands one message to the SMS provider. A refused or failed request throws, so
 * the queue tries again later.
 *
 * shortcut: request formats follow each provider's published API and are not yet
 * checked against a live account; do that when the business signs up.
 */
class DeliverSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public string $phone, public string $text) {}

    public function handle(Settings $settings): void
    {
        $sms = $settings->get(SettingGroup::Sms);
        // Providers want 01XXXXXXXXX with the country code.
        $number = '88'.Customer::localPhone($this->phone);

        match (SmsProvider::from($sms['provider'])) {
            SmsProvider::Log => Log::info('SMS (test mode, not sent)', ['to' => $number, 'text' => $this->text]),
            SmsProvider::SslWireless => $this->check(Http::timeout(15)->post('https://smsplus.sslwireless.com/api/v3/send-sms', [
                'api_token' => $sms['api_key'],
                'sid' => $sms['sender_id'],
                'msisdn' => $number,
                'sms' => $this->text,
                'csms_id' => substr(md5($number.$this->text.microtime()), 0, 20),
            ])->json('status') === 'SUCCESS'),
            SmsProvider::BulkSmsBd => $this->check(Http::timeout(15)->asForm()->post('https://bulksmsbd.net/api/smsapi', [
                'api_key' => $sms['api_key'],
                'senderid' => $sms['sender_id'],
                'number' => $number,
                'message' => $this->text,
                'type' => 'text',
            ])->json('response_code') === 202),
        };
    }

    private function check(bool $accepted): void
    {
        if (! $accepted) {
            throw new RuntimeException('The SMS provider did not accept the message.');
        }
    }
}

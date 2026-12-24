<?php

namespace App\Actions\Sms;

use App\Enums\SettingGroup;
use App\Enums\SmsEvent;
use App\Jobs\DeliverSms;
use App\Models\Customer;
use App\Support\Settings;

/**
 * Fills in the event's template (Settings › SMS & notifications) and queues it
 * for the customer, after the transaction commits. Switched-off events send
 * nothing, except the one-time code customers sign in with.
 */
class SendSms
{
    public function __construct(private Settings $settings) {}

    /**
     * @param  array<string, string>  $values  extra placeholders, e.g. ['amount' => '1,000']
     */
    public function handle(Customer $customer, SmsEvent $event, array $values = []): void
    {
        $template = $this->settings->get(SettingGroup::Sms)['events'][$event->value] ?? null;

        if (! ($template['enabled'] ?? false) && ! $event->required()) {
            return;
        }

        $this->text($customer, $template['template'] ?? $event->defaultTemplate(), $values, $event->required() ? 'default' : 'low');
    }

    /**
     * Sends this text with {name}, {customer_id} and {package} filled in.
     *
     * @param  array<string, string>  $values
     * @param  string  $queue  "low" is worked only when "default" is empty: a sign-in code cannot wait behind thousands of bills
     */
    public function text(Customer $customer, string $template, array $values = [], string $queue = 'low'): void
    {
        $placeholders = [
            'name' => $customer->name,
            'customer_id' => (string) $customer->code,
            'package' => $customer->package->name,
            ...$values,
        ];
        $text = strtr($template, array_combine(
            array_map(fn (string $key) => '{'.$key.'}', array_keys($placeholders)),
            $placeholders,
        ));

        DeliverSms::dispatch($customer->phone, $text)->onQueue($queue)->afterCommit();
    }

    /** 100050 paisa as "1,000.50"; whole amounts without ".00". The templates say "Tk" themselves. */
    public static function amount(int $minor): string
    {
        return number_format($minor / 100, $minor % 100 === 0 ? 0 : 2);
    }
}

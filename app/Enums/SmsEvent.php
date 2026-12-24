<?php

namespace App\Enums;

/**
 * Messages sent to customers. Each template may use the words in placeholders(),
 * like {name}. Amounts say "Tk", not "৳": one Bangla
 * character makes the whole SMS Unicode, which halves its length.
 */
enum SmsEvent: string
{
    case InvoiceIssued = 'invoice_issued';
    case DueReminder = 'due_reminder';
    case PaymentReceived = 'payment_received';
    case Suspended = 'suspended';
    case Restored = 'restored';
    case LoginCode = 'login_code';
    case TicketAnswered = 'ticket_answered';
    case FairUseReached = 'fair_use_reached';

    public function label(): string
    {
        return match ($this) {
            self::InvoiceIssued => 'New bill',
            self::DueReminder => 'Payment reminder',
            self::PaymentReceived => 'Payment received',
            self::Suspended => 'Connection suspended',
            self::Restored => 'Connection restored',
            self::LoginCode => 'One-time code',
            self::TicketAnswered => 'Support answer',
            self::FairUseReached => 'Fair use reached',
        };
    }

    public function defaultTemplate(): string
    {
        return match ($this) {
            self::InvoiceIssued => 'Dear {name}, your {package} bill of Tk {amount} is due on {due_date}. ID: {customer_id}',
            self::DueReminder => 'Dear {name}, please pay Tk {amount} by {due_date} to keep your internet running. ID: {customer_id}',
            self::PaymentReceived => 'Thank you {name}. We received Tk {amount}. ID: {customer_id}',
            self::Suspended => 'Dear {name}, your internet is paused for an unpaid bill of Tk {amount}. Pay to reconnect. ID: {customer_id}',
            self::Restored => 'Dear {name}, your internet is back on. Thank you. ID: {customer_id}',
            self::LoginCode => 'Your code is {code}. It expires in 5 minutes. Never share it with anyone.',
            self::TicketAnswered => 'Dear {name}, we answered your support request #{ticket}. Sign in to My account to read it. ID: {customer_id}',
            self::FairUseReached => 'Dear {name}, you used the {limit} GB fair use of {package} for this month. Your speed until {reset}: {speed}. ID: {customer_id}',
        };
    }

    /** When it is sent, for the settings page. */
    public function description(): string
    {
        return match ($this) {
            self::InvoiceIssued => 'Sent when the bill is created.',
            self::DueReminder => 'Sent before the due date. Billing rules sets the days; 0 days sends none.',
            self::PaymentReceived => 'Sent when a payment is recorded.',
            self::Suspended => 'Sent when a bill is still unpaid after the grace days.',
            self::Restored => 'Sent when they pay and are back online.',
            self::LoginCode => 'Always sent: customers need it to sign in.',
            self::TicketAnswered => 'Sent when staff answer a support request.',
            self::FairUseReached => 'Sent when they reach the monthly limit of their package.',
        };
    }

    /**
     * What SendSms can fill in: the first three for every message, the rest from
     * the code that sends it.
     *
     * @return list<string>
     */
    public function placeholders(): array
    {
        return ['name', 'customer_id', 'package', ...match ($this) {
            self::InvoiceIssued, self::DueReminder => ['amount', 'due_date'],
            self::PaymentReceived, self::Suspended => ['amount'],
            self::Restored => [],
            self::LoginCode => ['code'],
            self::TicketAnswered => ['ticket'],
            self::FairUseReached => ['limit', 'speed', 'reset'],
        }];
    }

    /** Sent even when switched off: without it customers cannot sign in. */
    public function required(): bool
    {
        return $this === self::LoginCode;
    }

    /** @return array<string, array{enabled: bool, template: string}> */
    public static function defaults(): array
    {
        $events = [];

        foreach (self::cases() as $event) {
            $events[$event->value] = ['enabled' => true, 'template' => $event->defaultTemplate()];
        }

        return $events;
    }
}

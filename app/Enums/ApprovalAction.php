<?php

namespace App\Enums;

/** What needs a second person's yes. */
enum ApprovalAction: string
{
    case Refund = 'refund';
    case PriceChange = 'price_change';
    case BulkSuspend = 'bulk_suspend';
    case BulkRestore = 'bulk_restore';
    case BulkSms = 'bulk_sms';
    case BulkMove = 'bulk_move';

    public function label(): string
    {
        return match ($this) {
            self::Refund => 'Refund',
            self::PriceChange => 'Price change',
            self::BulkSuspend => 'Suspend customers',
            self::BulkRestore => 'Restore customers',
            self::BulkSms => 'Send an SMS',
            self::BulkMove => 'Move customers to another package',
        };
    }

    /** The changes staff make to the customers they tick on the list. */
    public const ON_CUSTOMER_LIST = [self::BulkSuspend, self::BulkRestore, self::BulkSms];

    /** Whether a change on the customer list is for a customer like this one. */
    public function fits(CustomerStatus $status, bool $suspendedUnpaid): bool
    {
        return match ($this) {
            self::BulkSuspend => $status === CustomerStatus::Active,
            // An unpaid bill is settled by paying it.
            self::BulkRestore => $status === CustomerStatus::Suspended && ! $suspendedUnpaid,
            self::BulkSms => in_array($status, [CustomerStatus::Active, CustomerStatus::Suspended], true),
            default => false,
        };
    }

    /** Whoever manages this area may approve it for someone else. */
    public function area(): Area
    {
        return match ($this) {
            self::Refund => Area::Refunds,
            self::PriceChange, self::BulkMove => Area::Packages,
            self::BulkSuspend, self::BulkRestore => Area::SuspendKick,
            self::BulkSms => Area::Customers,
        };
    }
}

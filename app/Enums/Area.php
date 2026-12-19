<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * The parts of the admin console a role can be given access to.
 */
enum Area: string
{
    use HasOptions;

    case Customers = 'customers';
    case SuspendKick = 'suspend';
    case Packages = 'packages';
    case Network = 'network';
    case Upstream = 'upstream';
    case Billing = 'billing';
    case Refunds = 'refunds';
    case Settings = 'settings';
    case Staff = 'staff';
    case Reports = 'reports';
    case ActivityLog = 'activity';

    public function label(): string
    {
        return match ($this) {
            self::Customers => 'Customers',
            self::SuspendKick => 'Suspend & kick',
            self::Packages => 'Packages & prices',
            self::Network => 'Routers & network',
            self::Upstream => 'Upstream & IIG',
            self::Billing => 'Invoices & payments',
            self::Refunds => 'Refunds',
            self::Settings => 'Company & payment settings',
            self::Staff => 'Staff & roles',
            self::Reports => 'Reports',
            self::ActivityLog => 'Activity log',
        };
    }
}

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

    /** The heading it is listed under on the role page. */
    public function group(): string
    {
        return match ($this) {
            self::Customers, self::SuspendKick, self::Packages => 'Customers',
            self::Network, self::Upstream => 'Network',
            self::Billing, self::Refunds, self::Reports => 'Money',
            self::Settings, self::Staff, self::ActivityLog => 'Administration',
        };
    }

    /**
     * The levels that make a difference here, lowest first: there is nothing to
     * view about suspending or refunding, and nothing to change in a report.
     *
     * @return list<AccessLevel>
     */
    public function levels(): array
    {
        return match ($this) {
            self::SuspendKick, self::Refunds => [AccessLevel::None, AccessLevel::Manage],
            self::Reports, self::ActivityLog => [AccessLevel::None, AccessLevel::View],
            default => AccessLevel::cases(),
        };
    }

    /** The area a role must at least see before this one is any use: a refund is made on a bill, and a bill is a customer's. */
    public function needs(): ?self
    {
        return match ($this) {
            self::SuspendKick, self::Billing => self::Customers,
            self::Refunds => self::Billing,
            default => null,
        };
    }

    /** Packages and settings are the same for every region, so only all-region roles change them. */
    public function isCompanyWide(): bool
    {
        return in_array($this, [self::Packages, self::Settings], true);
    }

    /** What a role can do here with $level. */
    public function description(AccessLevel $level): string
    {
        if ($level === AccessLevel::None) {
            return 'Hidden from this role.';
        }

        $manage = $level === AccessLevel::Manage;

        return match ($this) {
            self::Customers => $manage ? 'Everything in View, and add, edit, import and text customers. Opens their portal if the role also sees bills.' : 'See customers, answer support tickets and do jobs.',
            self::SuspendKick => 'Suspend and restore customers, and restart their connection.',
            self::Packages => $manage ? 'See, add and change packages and prices.' : 'See packages and prices.',
            self::Network => $manage ? 'See, add and change routers, POPs, fiber boxes and static IPs.' : 'See routers, POPs, fiber boxes, static IPs and the live map.',
            self::Upstream => $manage ? 'See, add and change bandwidth links.' : 'See bandwidth links.',
            self::Billing => $manage ? 'See bills and record payments.' : 'See bills and payments.',
            self::Refunds => 'Refund online payments.',
            self::Settings => $manage ? 'See and change all settings.' : 'See all settings. Saved keys stay hidden.',
            self::Staff => $manage ? 'Invite staff and change what they can do.' : 'See staff and roles.',
            self::Reports => 'See the monthly reports.',
            self::ActivityLog => 'See who changed what.',
        };
    }
}

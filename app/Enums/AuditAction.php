<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Everything written to the activity log.
 */
enum AuditAction: string
{
    use HasOptions;

    case SignedIn = 'auth.signed_in';
    case StaffInvited = 'staff.invited';
    case StaffAccessChanged = 'staff.access_changed';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case SettingsUpdated = 'settings.updated';
    case PaymentMethodUpdated = 'payment_method.updated';
    case PackageCreated = 'package.created';
    case PackageUpdated = 'package.updated';
    case PopCreated = 'pop.created';
    case PopUpdated = 'pop.updated';
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case KycVerified = 'customer.kyc_verified';
    case CustomerKicked = 'customer.kicked';
    case RouterCreated = 'router.created';
    case RouterUpdated = 'router.updated';
    case UpstreamLinkCreated = 'upstream.created';
    case UpstreamLinkUpdated = 'upstream.updated';
    case IpBlockCreated = 'ip_block.created';
    case IpBlockUpdated = 'ip_block.updated';
    case StaticIpAssigned = 'static_ip.assigned';
    case StaticIpReleased = 'static_ip.released';
    case PaymentRecorded = 'payment.recorded';
    case RefundRecorded = 'payment.refunded';
    case CustomerSuspendedUnpaid = 'customer.suspended_unpaid';
    case CustomerRestoredPaid = 'customer.restored_paid';
    case RouterLoginChanged = 'customer.router_login_changed';
    case AccountPasswordChanged = 'customer.account_password_changed';
    case PackageUpgraded = 'customer.package_upgraded';

    public function label(): string
    {
        return match ($this) {
            self::SignedIn => 'Signed in',
            self::StaffInvited => 'Invited staff',
            self::StaffAccessChanged => 'Changed staff access',
            self::RoleCreated => 'Created role',
            self::RoleUpdated => 'Edited role',
            self::RoleDeleted => 'Deleted role',
            self::SettingsUpdated => 'Changed settings',
            self::PaymentMethodUpdated => 'Changed payment method',
            self::PackageCreated => 'Created package',
            self::PackageUpdated => 'Edited package',
            self::PopCreated => 'Added POP',
            self::PopUpdated => 'Edited POP',
            self::CustomerCreated => 'Added customer',
            self::CustomerUpdated => 'Edited customer',
            self::KycVerified => 'Checked customer NID',
            self::CustomerKicked => 'Disconnected customer',
            self::RouterCreated => 'Added router',
            self::RouterUpdated => 'Edited router',
            self::UpstreamLinkCreated => 'Added upstream link',
            self::UpstreamLinkUpdated => 'Edited upstream link',
            self::IpBlockCreated => 'Added IP block',
            self::IpBlockUpdated => 'Edited IP block',
            self::StaticIpAssigned => 'Assigned static IP',
            self::StaticIpReleased => 'Released static IP',
            self::PaymentRecorded => 'Recorded payment',
            self::RefundRecorded => 'Recorded refund',
            self::CustomerSuspendedUnpaid => 'Suspended for an unpaid bill',
            self::CustomerRestoredPaid => 'Restored after payment',
            self::RouterLoginChanged => 'Changed their router login',
            self::AccountPasswordChanged => 'Set their account password',
            self::PackageUpgraded => 'Upgraded their package',
        };
    }
}

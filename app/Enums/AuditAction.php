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
    case RegionCreated = 'region.created';
    case RegionUpdated = 'region.updated';
    case PopCreated = 'pop.created';
    case PopUpdated = 'pop.updated';
    case FiberBoxCreated = 'fiber_box.created';
    case FiberBoxUpdated = 'fiber_box.updated';
    case FiberBoxDeleted = 'fiber_box.deleted';
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case FiberPortChanged = 'customer.fiber_port_changed';
    case KycVerified = 'customer.kyc_verified';
    case NidSent = 'customer.nid_sent';
    case CustomerKicked = 'customer.kicked';
    case PortalOpened = 'customer.portal_opened';
    case SmsSent = 'customer.sms_sent';
    case FieldJobPlanned = 'field_job.planned';
    case FieldJobFinished = 'field_job.finished';
    case FieldJobCancelled = 'field_job.cancelled';
    case RouterCreated = 'router.created';
    case RouterUpdated = 'router.updated';
    case RouterCommandsViewed = 'router.commands_viewed';
    case UpstreamLinkCreated = 'upstream.created';
    case UpstreamLinkUpdated = 'upstream.updated';
    case IpBlockCreated = 'ip_block.created';
    case IpBlockUpdated = 'ip_block.updated';
    case StaticIpAssigned = 'static_ip.assigned';
    case StaticIpReleased = 'static_ip.released';
    case WalletChanged = 'wallet.changed';
    case PaymentStarted = 'payment.started';
    case PaymentRecorded = 'payment.recorded';
    case RefundRecorded = 'payment.refunded';
    case CustomerSuspendedUnpaid = 'customer.suspended_unpaid';
    case CustomerRestoredPaid = 'customer.restored_paid';
    case RouterLoginChanged = 'customer.router_login_changed';
    case AccountPasswordChanged = 'customer.account_password_changed';
    case PackageUpgraded = 'customer.package_upgraded';
    case ApprovalRequested = 'approval.requested';
    case ApprovalGranted = 'approval.granted';
    case ApprovalDeclined = 'approval.declined';
    case ApprovalWithdrawn = 'approval.withdrawn';
    case ApprovalNotNeeded = 'approval.not_needed';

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
            self::RegionCreated => 'Added region',
            self::RegionUpdated => 'Edited region',
            self::PopCreated => 'Added POP',
            self::PopUpdated => 'Edited POP',
            self::FiberBoxCreated => 'Added fiber box',
            self::FiberBoxUpdated => 'Edited fiber box',
            self::FiberBoxDeleted => 'Deleted fiber box',
            self::CustomerCreated => 'Added customer',
            self::CustomerUpdated => 'Edited customer',
            self::FiberPortChanged => 'Changed their fiber port',
            self::KycVerified => 'Checked customer NID',
            self::NidSent => 'Sent their NID',
            self::CustomerKicked => 'Restarted connection',
            self::PortalOpened => 'Opened the customer portal of',
            self::SmsSent => 'Sent an SMS to customers',
            self::FieldJobPlanned => 'Planned a technician job',
            self::FieldJobFinished => 'Finished a technician job',
            self::FieldJobCancelled => 'Cancelled a technician job',
            self::RouterCreated => 'Added router',
            self::RouterUpdated => 'Edited router',
            self::RouterCommandsViewed => 'Opened setup commands of router',
            self::UpstreamLinkCreated => 'Added upstream link',
            self::UpstreamLinkUpdated => 'Edited upstream link',
            self::IpBlockCreated => 'Added IP block',
            self::IpBlockUpdated => 'Edited IP block',
            self::StaticIpAssigned => 'Assigned static IP',
            self::StaticIpReleased => 'Released static IP',
            self::WalletChanged => 'Changed a reseller\'s wallet',
            self::PaymentStarted => 'Opened the payment page for',
            self::PaymentRecorded => 'Recorded payment',
            self::RefundRecorded => 'Recorded refund',
            self::CustomerSuspendedUnpaid => 'Suspended for an unpaid bill',
            self::CustomerRestoredPaid => 'Restored after payment',
            self::RouterLoginChanged => 'Changed their router login',
            self::AccountPasswordChanged => 'Set their account password',
            self::PackageUpgraded => 'Upgraded their package',
            self::ApprovalRequested => 'Asked for approval',
            self::ApprovalGranted => 'Approved a request',
            self::ApprovalDeclined => 'Declined a request',
            self::ApprovalWithdrawn => 'Withdrew their request',
            self::ApprovalNotNeeded => 'Went ahead, nobody else can approve',
        };
    }
}

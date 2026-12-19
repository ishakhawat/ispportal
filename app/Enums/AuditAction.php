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
        };
    }
}

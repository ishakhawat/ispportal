<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * A staff member inside a customer's portal. The customer is signed in with their own
 * guard, beside the staff member, so every portal page works; this remembers that it is
 * staff, so what they do is saved under their name. Ends after 30 minutes.
 */
class StaffVisit
{
    /** In the session: the staff member's id and when the visit ends. */
    public const KEY = 'portal.staff';

    private const MINUTES = 30;

    public static function start(User $staff, Customer $customer): void
    {
        Auth::guard('customer')->login($customer);
        session([self::KEY => ['id' => $staff->id, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]]);
    }

    /** Who is visiting; null when the customer is here themselves. */
    public static function staff(): ?User
    {
        $staff = self::isOn() ? request()->user('web') : null;

        return $staff instanceof User && $staff->id === session(self::KEY.'.id') ? $staff : null;
    }

    public static function isOn(): bool
    {
        return request()->hasSession() && session()->has(self::KEY);
    }

    /** Asked on every page, so taking a right away ends the visit at once. */
    public static function mayGoOn(Customer $customer): bool
    {
        return now()->getTimestamp() < session(self::KEY.'.until') && self::staff()?->can('openPortal', $customer) === true;
    }

    /** For the activity log. */
    public static function by(): string
    {
        return self::staff() ? 'staff, in the customer portal' : 'the customer, in the portal';
    }
}

<?php

namespace App\Listeners;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Logs every successful sign-in (password, two-factor or passkey) with its IP.
 */
class RecordSignIn
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            AuditLog::record(AuditAction::SignedIn, $event->user, by: $event->user);
        }
    }
}

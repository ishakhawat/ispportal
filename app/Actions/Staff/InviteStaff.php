<?php

namespace App\Actions\Staff;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class InviteStaff
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Creates the account with an unusable random password; send() then emails a link
     * to choose one. Following that link proves the email, so it is marked verified.
     *
     * @param  array<string, mixed>  $data  validated: name, email, role_id, region_id
     */
    public function handle(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Str::password(64),
            ]);
            $user->forceFill([
                'role_id' => $data['role_id'],
                'region_id' => $data['region_id'] ?? null,
                'email_verified_at' => now(),
            ])->save();

            AuditLog::record(AuditAction::StaffInvited, $user, after: $user->only(['name', 'email', 'role_id', 'region_id']));

            return $user;
        });
    }

    /** Emails a link to choose a password. An earlier link stops working. */
    public function send(User $user): void
    {
        $user->notify(new StaffInvitation(Password::broker()->createToken($user), $this->settings->brand()['name']));
    }
}

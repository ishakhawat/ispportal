<?php

namespace App\Actions\Radius;

use App\Actions\Packages\BuildRateLimit;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\Package;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Writes what FreeRADIUS checks when a customer's router connects. A customer who
 * may not get online has no rows, so FreeRADIUS rejects them.
 *
 * PPPoE logs in by username and password; DHCP is known by the router's MAC, which
 * MikroTik sends as the username with no password. Static IP customers do not use
 * RADIUS. Speeds follow night boost. When an online customer's speed or access
 * changes, UpdateLiveSessions applies it to their session after the commit.
 */
class SyncRadiusLogin
{
    public function __construct(private BuildRateLimit $rateLimit, private Settings $settings) {}

    /** Call inside the transaction that saves the customer. */
    public function handle(Customer $customer): void
    {
        $old = DB::table('radreply')->where('customer_id', $customer->id)->where('attribute', 'Mikrotik-Rate-Limit')->first(['username', 'value']);

        DB::table('radcheck')->where('customer_id', $customer->id)->delete();
        DB::table('radreply')->where('customer_id', $customer->id)->delete();

        $username = $this->username($customer);
        $rate = $username === null ? null : $this->rate($this->package($customer));

        if ($old) {
            $this->updateLive($old->username, $old->value, $username, $rate);
        }

        if ($username === null) {
            return;
        }

        DB::table('radcheck')->insert([
            'customer_id' => $customer->id,
            'username' => $username,
            ...($customer->connection_type === ConnectionType::Pppoe
                // CHAP and MS-CHAPv2 need the password itself, not a hash.
                ? ['attribute' => 'Cleartext-Password', 'value' => (string) $customer->pppoe_password]
                : ['attribute' => 'Auth-Type', 'value' => 'Accept']),
            'op' => ':=',
        ]);

        DB::table('radreply')->insert([
            'customer_id' => $customer->id,
            'username' => $username,
            'attribute' => 'Mikrotik-Rate-Limit',
            'op' => ':=',
            'value' => $rate,
        ]);
    }

    /**
     * Gives every customer on the package its speed right now: after an edit, and
     * each minute for night boost. Only rows that differ change, so it is cheap to repeat.
     */
    public function updateSpeed(Package $package): void
    {
        $rate = $this->rate($package);
        $changed = DB::table('radreply')
            ->where('attribute', 'Mikrotik-Rate-Limit')
            ->whereIn('customer_id', $package->customers()->select('id'))
            ->where('value', '!=', $rate);

        $usernames = array_map(strval(...), (clone $changed)->pluck('username')->all());
        $changed->update(['value' => $rate]);

        foreach (array_chunk($usernames, 500) as $chunk) {
            UpdateLiveSessions::dispatch($chunk, $rate)->afterCommit();
        }
    }

    /** The customer's package now: a relation loaded before the save still holds the old one. */
    private function package(Customer $customer): Package
    {
        $package = $customer->package;

        return $package->id === $customer->package_id ? $package : $customer->package()->firstOrFail();
    }

    private function rate(Package $package): string
    {
        return $this->rateLimit->handle($package, boosted: $package->isBoostedAt($this->settings->now()));
    }

    /** Sends an online customer the change: a new speed, or a disconnect when their login went away or was renamed. */
    private function updateLive(string $oldUsername, string $oldRate, ?string $username, ?string $rate): void
    {
        if ($username !== $oldUsername) {
            UpdateLiveSessions::dispatch([$oldUsername], null)->afterCommit();
        } elseif ($rate !== $oldRate) {
            UpdateLiveSessions::dispatch([$username], $rate)->afterCommit();
        }
    }

    private function username(Customer $customer): ?string
    {
        // shortcut: suspended customers are refused outright; Slice 7 gives them the walled-garden profile instead, so they can still pay.
        if ($customer->status !== CustomerStatus::Active) {
            return null;
        }

        return match ($customer->connection_type) {
            ConnectionType::Pppoe => $customer->pppoe_username,
            ConnectionType::Dhcp => $customer->mac_address,
            ConnectionType::Static => null,
        };
    }
}

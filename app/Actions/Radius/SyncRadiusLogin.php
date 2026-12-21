<?php

namespace App\Actions\Radius;

use App\Actions\Packages\BuildRateLimit;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Jobs\UpdateLiveSessions;
use App\Models\Customer;
use App\Models\Package;
use App\Models\StaticIp;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Writes what FreeRADIUS checks when a customer's router connects. A customer who
 * may not get online has no rows, so FreeRADIUS rejects them.
 *
 * PPPoE logs in by username and password; DHCP is known by the router's MAC, which
 * MikroTik sends as the username with no password. Static IP customers do not use
 * RADIUS. A static IP goes to the router as Framed-IP-Address. Speeds follow night boost.
 * A suspended customer still logs in, slowly and in the UNPAID_LIST address list, which
 * the router lets reach only DNS and the portal, so they can pay. When an online
 * customer's speed or access changes, UpdateLiveSessions applies it after the commit.
 */
class SyncRadiusLogin
{
    /** The router address list for suspended customers (see the router setup commands). */
    public const UNPAID_LIST = 'unpaid';

    /** Enough to open the pay page. */
    private const UNPAID_RATE = '256k/256k';

    public function __construct(private BuildRateLimit $rateLimit, private Settings $settings) {}

    /** Call inside the transaction that saves the customer. */
    public function handle(Customer $customer): void
    {
        $old = DB::table('radreply')->where('customer_id', $customer->id)->get(['username', 'attribute', 'value'])->keyBy('attribute');

        DB::table('radcheck')->where('customer_id', $customer->id)->delete();
        DB::table('radreply')->where('customer_id', $customer->id)->delete();

        $username = $this->username($customer);
        $walled = $customer->status === CustomerStatus::Suspended;
        $rate = match (true) {
            $username === null => null,
            $walled => self::UNPAID_RATE,
            default => $this->rate($this->package($customer)),
        };
        // Read fresh: the relation may have been loaded before an assign or release.
        $ip = StaticIp::query()->where('customer_id', $customer->id)->value('ip');

        if ($old->has('Mikrotik-Rate-Limit')) {
            $this->updateLive(
                $old['Mikrotik-Rate-Limit']->username,
                $old['Mikrotik-Rate-Limit']->value,
                $old->get('Framed-IP-Address')?->value,
                $old->has('Mikrotik-Address-List'),
                $username, $rate, $ip, $walled,
            );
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

        if ($walled) {
            DB::table('radreply')->insert([
                'customer_id' => $customer->id,
                'username' => $username,
                'attribute' => 'Mikrotik-Address-List',
                'op' => ':=',
                'value' => self::UNPAID_LIST,
            ]);
        }

        if ($ip !== null) {
            DB::table('radreply')->insert([
                'customer_id' => $customer->id,
                'username' => $username,
                'attribute' => 'Framed-IP-Address',
                'op' => ':=',
                'value' => $ip,
            ]);
        }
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
            // Suspended customers keep the slow walled-garden speed.
            ->whereIn('customer_id', $package->customers()->where('status', CustomerStatus::Active)->select('id'))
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

    /**
     * Sends an online customer the change: a new speed, or a disconnect when their
     * login went away or was renamed, their address changed, or they were suspended
     * or restored (they reconnect to get the new address or address list).
     */
    private function updateLive(string $oldUsername, string $oldRate, ?string $oldIp, bool $wasWalled, ?string $username, ?string $rate, ?string $ip, bool $walled): void
    {
        if ($username !== $oldUsername || $ip !== $oldIp || $walled !== $wasWalled) {
            UpdateLiveSessions::dispatch([$oldUsername], null)->afterCommit();
        } elseif ($rate !== $oldRate) {
            UpdateLiveSessions::dispatch([$username], $rate)->afterCommit();
        }
    }

    private function username(Customer $customer): ?string
    {
        if (! in_array($customer->status, [CustomerStatus::Active, CustomerStatus::Suspended], true)) {
            return null;
        }

        return match ($customer->connection_type) {
            ConnectionType::Pppoe => $customer->pppoe_username,
            ConnectionType::Dhcp => $customer->mac_address,
            ConnectionType::Static => null,
        };
    }
}

<?php

namespace App\Actions\Radius;

use App\Actions\Packages\BuildRateLimit;
use App\Enums\ConnectionType;
use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\Package;
use Illuminate\Support\Facades\DB;

/**
 * Writes what FreeRADIUS checks when a customer's router connects. A customer who
 * may not get online has no rows, so FreeRADIUS rejects them.
 *
 * PPPoE logs in by username and password; DHCP is known by the router's MAC, which
 * MikroTik sends as the username with no password. Static IP customers do not use
 * RADIUS. Speed changes reach a connected router on its next login (CoA: Slice 5).
 */
class SyncRadiusLogin
{
    public function __construct(private BuildRateLimit $rateLimit) {}

    /** Call inside the transaction that saves the customer. */
    public function handle(Customer $customer): void
    {
        DB::table('radcheck')->where('customer_id', $customer->id)->delete();
        DB::table('radreply')->where('customer_id', $customer->id)->delete();

        $username = $this->username($customer);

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
            'value' => $this->rateLimit->handle($customer->package),
        ]);
    }

    /** A package's speed changed: every customer on it gets the new speed. */
    public function updateSpeed(Package $package): void
    {
        DB::table('radreply')
            ->where('attribute', 'Mikrotik-Rate-Limit')
            ->whereIn('customer_id', $package->customers()->select('id'))
            ->update(['value' => $this->rateLimit->handle($package)]);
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

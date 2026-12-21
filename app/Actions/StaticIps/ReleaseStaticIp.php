<?php

namespace App\Actions\StaticIps;

use App\Actions\Billing\AddProratedCharge;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\LineKind;
use App\Models\AuditLog;
use App\Models\IpBlock;
use App\Models\StaticIp;
use Illuminate\Support\Facades\DB;

/**
 * Takes a static IP back from its customer. The address rests for
 * IpBlock::REST_DAYS before anyone else can get it; an online customer is
 * disconnected once and comes back on a normal address. Unused billed days are credited.
 */
class ReleaseStaticIp
{
    public function __construct(private SyncRadiusLogin $radius, private AddProratedCharge $charge) {}

    public function handle(StaticIp $staticIp): void
    {
        DB::transaction(function () use ($staticIp) {
            $customer = $staticIp->customer;

            $staticIp->update(['customer_id' => null, 'released_at' => now()]);

            if ($customer) {
                $this->radius->handle($customer);
                // Credit the days already billed that they will not use.
                $this->charge->handle($customer, LineKind::StaticIp, "Static IP {$staticIp->ip} released", -$staticIp->price);
                AuditLog::record(AuditAction::StaticIpReleased, $customer, ['static_ip' => $staticIp->ip], null);
            }
        });
    }
}

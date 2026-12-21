<?php

namespace App\Actions\StaticIps;

use App\Actions\Billing\AddProratedCharge;
use App\Actions\Radius\SyncRadiusLogin;
use App\Enums\AuditAction;
use App\Enums\LineKind;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\IpBlock;
use App\Models\StaticIp;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a customer a static IP. The block row is locked while the address is
 * picked, and static_ips.ip is unique, so two staff can never hand out the same
 * address. An online customer is disconnected once to pick it up.
 */
class AssignStaticIp
{
    public function __construct(private SyncRadiusLogin $radius, private AddProratedCharge $charge) {}

    /**
     * @throws ValidationException when the customer has one, the address is taken or the block is full
     */
    public function handle(Customer $customer, IpBlock $block, ?string $ip, int $price): StaticIp
    {
        return DB::transaction(function () use ($customer, $block, $ip, $price) {
            $block = IpBlock::query()->lockForUpdate()->findOrFail($block->id);

            if (StaticIp::query()->where('customer_id', $customer->id)->exists()) {
                throw ValidationException::withMessages(['ip' => __(':name already has a static IP. Release it first.', ['name' => $customer->name])]);
            }

            $ip ??= $block->nextFree() ?? throw ValidationException::withMessages(['ip' => __('Every address in :cidr is taken or resting.', ['cidr' => $block->cidr()])]);

            if (in_array($ip, $block->takenIps(), true)) {
                throw ValidationException::withMessages(['ip' => __(':ip is assigned or was released less than :days days ago.', ['ip' => $ip, 'days' => IpBlock::REST_DAYS])]);
            }

            $staticIp = StaticIp::query()->updateOrCreate(['ip' => $ip], [
                'ip_block_id' => $block->id,
                'customer_id' => $customer->id,
                'price' => $price,
                'assigned_at' => now(),
                'released_at' => null,
            ]);

            $this->radius->handle($customer);
            $this->charge->handle($customer, LineKind::StaticIp, "Static IP {$ip}", $price);

            AuditLog::record(AuditAction::StaticIpAssigned, $customer, null, ['static_ip' => $ip, 'price' => $price]);

            return $staticIp;
        });
    }
}

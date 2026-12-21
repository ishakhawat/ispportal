<?php

namespace App\Actions\StaticIps;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\IpBlock;
use Illuminate\Support\Facades\DB;

/**
 * Adds an IP block or edits its price and upstream, and logs it. A new price
 * applies to new assignments; customers keep the price they were given.
 */
class SaveIpBlock
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(array $values, ?IpBlock $block = null): IpBlock
    {
        return DB::transaction(function () use ($values, $block) {
            $block ??= new IpBlock;
            $before = $block->exists ? $this->snapshot($block) : null;

            $block->fill($values)->save();

            AuditLog::record($before ? AuditAction::IpBlockUpdated : AuditAction::IpBlockCreated, $block, $before, $this->snapshot($block));

            return $block;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(IpBlock $block): array
    {
        return [
            'cidr' => $block->cidr(),
            'router' => $block->router()->value('name'),
            'upstream' => $block->upstream,
            'price' => $block->price,
        ];
    }
}

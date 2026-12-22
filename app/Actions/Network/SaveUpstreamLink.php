<?php

namespace App\Actions\Network;

use App\Enums\AuditAction;
use App\Enums\UpstreamStatus;
use App\Models\AuditLog;
use App\Models\UpstreamLink;
use Illuminate\Support\Facades\DB;

class SaveUpstreamLink
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(array $values, ?UpstreamLink $link = null): UpstreamLink
    {
        return DB::transaction(function () use ($values, $link) {
            $link ??= new UpstreamLink;
            $before = $link->exists ? $this->snapshot($link) : null;

            $link->fill($values);

            // Another port, or a link taken out of use: the old readings no longer say anything.
            if ($link->isDirty(['router_id', 'interface', 'in_use'])) {
                $link->forceFill(['status' => UpstreamStatus::Unknown, 'download_bps' => null, 'upload_bps' => null, 'rx_bytes' => null, 'tx_bytes' => null, 'checked_at' => null]);
            }

            $link->save();

            AuditLog::record($before ? AuditAction::UpstreamLinkUpdated : AuditAction::UpstreamLinkCreated, $link, $before, $this->snapshot($link));

            return $link;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(UpstreamLink $link): array
    {
        return [
            'name' => $link->name,
            'type' => $link->type->value,
            'provider' => $link->provider,
            'router' => $link->router()->value('name'),
            'interface' => $link->interface,
            'capacity_mbps' => $link->capacity_mbps,
            'price' => $link->price,
            'contract_ends_at' => $link->contract_ends_at?->toDateString(),
            'in_use' => $link->in_use,
        ];
    }
}

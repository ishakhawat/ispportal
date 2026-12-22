<?php

namespace App\Actions\Network;

use App\Enums\RouterStatus;
use App\Enums\UpstreamStatus;
use App\Models\Router;
use App\Models\UpstreamLink;
use App\Network\Drivers;
use App\Network\RouterError;

/**
 * Reads the ports of a router's upstream links: up or down, and the speed since the
 * last check. Run it after CheckRouter, so a router that is down is not asked again.
 */
class CheckUpstreamLinks
{
    /** Counters closer together than this give a rough speed; further apart, an old one. */
    private const MIN_SECONDS = 10;

    private const MAX_SECONDS = 300;

    public function __construct(private Drivers $drivers) {}

    public function handle(Router $router): void
    {
        $down = $router->status === RouterStatus::Unreachable;

        foreach (UpstreamLink::query()->where('router_id', $router->id)->where('in_use', true)->get() as $link) {
            try {
                $port = $down ? false : $this->drivers->for($router)->port($router, $link->interface);
            } catch (RouterError) {
                $down = true;
                $port = false;
            }

            $this->save($link, $port);
        }
    }

    /**
     * @param  array{running: bool, rx: int, tx: int}|null|false  $port  null: the router has no such port; false: it could not be asked
     */
    private function save(UpstreamLink $link, array|null|false $port): void
    {
        if (! $port) {
            $link->forceFill([
                'status' => $port === null ? UpstreamStatus::Missing : UpstreamStatus::Unknown,
                'download_bps' => null, 'upload_bps' => null, 'rx_bytes' => null, 'tx_bytes' => null, 'checked_at' => now(),
            ])->save();

            return;
        }

        $link->status = $port['running'] ? UpstreamStatus::Up : UpstreamStatus::Down;
        $seconds = $link->checked_at && $link->rx_bytes !== null ? (int) $link->checked_at->diffInSeconds(now()) : null;

        if ($seconds === null || $seconds >= self::MIN_SECONDS) {
            // Received on the port that faces the provider is what customers download.
            $link->forceFill([
                'download_bps' => $this->rate($link->rx_bytes, $port['rx'], $seconds),
                'upload_bps' => $this->rate($link->tx_bytes, $port['tx'], $seconds),
                'rx_bytes' => $port['rx'],
                'tx_bytes' => $port['tx'],
                'checked_at' => now(),
            ]);
        }

        $link->save();
    }

    /** Null for a first reading, an old one, or counters that restarted with the router. */
    private function rate(?int $before, int $now, ?int $seconds): ?int
    {
        return $before === null || ! $seconds || $seconds > self::MAX_SECONDS || $now < $before ? null : intdiv(($now - $before) * 8, $seconds);
    }
}

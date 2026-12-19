<?php

namespace App\Actions\Packages;

use App\Enums\AfterLimit;
use App\Models\Package;

/**
 * Builds the Mikrotik-Rate-Limit RADIUS value for a package. MikroTik reads it from
 * the router's side, so upload comes first:
 *   up/down [burstUp/burstDown thresholdUp/thresholdDown seconds/seconds]
 */
class BuildRateLimit
{
    /** Burst starts once the average falls below 75% of the normal speed: MikroTik's usual setting. */
    private const THRESHOLD_PERCENT = 75;

    /**
     * Over the fair-use limit wins over night boost, and neither keeps the burst.
     */
    public function handle(Package $package, bool $boosted = false, bool $overFairUse = false): string
    {
        $percent = match (true) {
            $overFairUse && $package->after_limit && $package->after_limit !== AfterLimit::NotifyOnly => $package->after_limit->percent(),
            $boosted && $package->night_boost && $package->night_speed => $package->night_speed->percent(),
            default => 100,
        };

        $rate = $this->pair(
            $this->scale($package->upload_kbps, $percent),
            $this->scale($package->download_kbps, $percent),
        );

        if ($percent !== 100 || ! $package->burst_kbps || ! $package->burst_seconds) {
            return $rate;
        }

        // Upload bursts by the same ratio as download.
        $burstUp = intdiv($package->upload_kbps * $package->burst_kbps, $package->download_kbps);

        return implode(' ', [
            $rate,
            $this->pair($burstUp, $package->burst_kbps),
            $this->pair(
                $this->scale($package->upload_kbps, self::THRESHOLD_PERCENT),
                $this->scale($package->download_kbps, self::THRESHOLD_PERCENT),
            ),
            "{$package->burst_seconds}/{$package->burst_seconds}",
        ]);
    }

    private function scale(int $kbps, int $percent): int
    {
        return intdiv($kbps * $percent, 100);
    }

    private function pair(int $upKbps, int $downKbps): string
    {
        return $this->speed($upKbps).'/'.$this->speed($downKbps);
    }

    /** Whole megabits as "10M", anything else as "7500k". */
    private function speed(int $kbps): string
    {
        return $kbps % 1000 === 0 ? intdiv($kbps, 1000).'M' : "{$kbps}k";
    }
}

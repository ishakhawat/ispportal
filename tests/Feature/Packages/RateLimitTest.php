<?php

namespace Tests\Feature\Packages;

use App\Actions\Packages\BuildRateLimit;
use App\Enums\AfterLimit;
use App\Enums\BoostNights;
use App\Enums\BoostSpeed;
use App\Models\Package;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The Mikrotik-Rate-Limit string and night-boost window. No database: the
 * package is built in memory.
 */
class RateLimitTest extends TestCase
{
    /** @param  array<string, mixed>  $attributes */
    private function package(array $attributes = []): Package
    {
        return new Package([
            'download_kbps' => 10000,
            'upload_kbps' => 10000,
            ...$attributes,
        ]);
    }

    /** @return array<string, array{array<string, mixed>, bool, bool, string}> */
    public static function cases(): array
    {
        $burst = ['burst_kbps' => 15000, 'burst_seconds' => 30];
        $boost = ['night_boost' => true, 'night_speed' => BoostSpeed::Double];

        return [
            'plain' => [[], false, false, '10M/10M'],
            'upload first' => [['download_kbps' => 20000, 'upload_kbps' => 5000], false, false, '5M/20M'],
            'burst with 75% threshold' => [$burst, false, false, '10M/10M 15M/15M 7500k/7500k 30/30'],
            'burst keeps the upload ratio' => [['download_kbps' => 20000, 'upload_kbps' => 10000, 'burst_kbps' => 30000, 'burst_seconds' => 20], false, false, '10M/20M 15M/30M 7500k/15M 20/20'],
            'night boost drops the burst' => [[...$burst, ...$boost], true, false, '20M/20M'],
            'one and a half times' => [['download_kbps' => 15000, 'upload_kbps' => 15000, 'night_boost' => true, 'night_speed' => BoostSpeed::OneAndHalf], true, false, '22500k/22500k'],
            'boost asked but package has none' => [$burst, true, false, '10M/10M 15M/15M 7500k/7500k 30/30'],
            'over fair use at half speed' => [['fair_use_gb' => 500, 'after_limit' => AfterLimit::HalfSpeed], false, true, '5M/5M'],
            'over fair use at quarter speed' => [['fair_use_gb' => 500, 'after_limit' => AfterLimit::QuarterSpeed], false, true, '2500k/2500k'],
            'fair use beats night boost' => [[...$boost, 'fair_use_gb' => 500, 'after_limit' => AfterLimit::HalfSpeed], true, true, '5M/5M'],
            'notify only keeps the speed' => [[...$burst, 'fair_use_gb' => 500, 'after_limit' => AfterLimit::NotifyOnly], false, true, '10M/10M 15M/15M 7500k/7500k 30/30'],
        ];
    }

    /** @param  array<string, mixed>  $attributes */
    #[DataProvider('cases')]
    public function test_builds_the_rate_limit(array $attributes, bool $boosted, bool $overFairUse, string $expected)
    {
        $this->assertSame($expected, (new BuildRateLimit)->handle($this->package($attributes), $boosted, $overFairUse));
    }

    /** @return array<string, array{string, string, BoostNights, string, bool}> */
    public static function windows(): array
    {
        // 2026-12-23 is a Wednesday, 24 Thursday, 25 Friday, 26 Saturday, 27 Sunday.
        return [
            'before midnight' => ['22:00', '06:00', BoostNights::Every, '2026-12-23 23:30', true],
            'after midnight' => ['22:00', '06:00', BoostNights::Every, '2026-12-24 03:00', true],
            'ends exactly at the end time' => ['22:00', '06:00', BoostNights::Every, '2026-12-24 06:00', false],
            'evening before start' => ['22:00', '06:00', BoostNights::Every, '2026-12-24 21:59', false],
            'same-day window' => ['01:00', '05:00', BoostNights::Every, '2026-12-24 04:59', true],
            'outside same-day window' => ['01:00', '05:00', BoostNights::Every, '2026-12-24 05:00', false],
            'Thursday night, early Friday' => ['00:00', '08:00', BoostNights::Weekend, '2026-12-25 02:00', true],
            'Friday night, early Saturday' => ['00:00', '08:00', BoostNights::Weekend, '2026-12-26 02:00', true],
            'Saturday night is not weekend' => ['00:00', '08:00', BoostNights::Weekend, '2026-12-27 02:00', false],
            'Wednesday night is not weekend' => ['00:00', '08:00', BoostNights::Weekend, '2026-12-24 02:00', false],
            'Thursday 23:00 counts' => ['22:00', '06:00', BoostNights::Weekend, '2026-12-24 23:00', true],
        ];
    }

    #[DataProvider('windows')]
    public function test_night_boost_window(string $start, string $end, BoostNights $nights, string $at, bool $boosted)
    {
        $package = $this->package([
            'night_boost' => true,
            'night_start' => $start,
            'night_end' => $end,
            'night_speed' => BoostSpeed::Double,
            'night_days' => $nights,
        ]);

        $this->assertSame($boosted, $package->isBoostedAt(CarbonImmutable::parse($at, 'Asia/Dhaka')));
    }

    public function test_no_boost_when_switched_off()
    {
        $package = $this->package(['night_boost' => false, 'night_start' => '00:00', 'night_end' => '08:00', 'night_days' => BoostNights::Every]);

        $this->assertFalse($package->isBoostedAt(CarbonImmutable::parse('2026-12-24 02:00')));
    }
}

<?php

namespace App\Enums;

/**
 * Which part of a customer's or a box's line to check first. A guess from who else is
 * offline, never a measurement: only the optical equipment (OLT) can see a cut cable.
 */
enum FiberFault: string
{
    case None = 'none';
    case HomeCable = 'home_cable';
    case SomeHomes = 'some_homes';
    case Box = 'box';
    case Zone = 'zone';
    case Alone = 'alone';
    case NoBox = 'no_box';
    case NotReported = 'not_reported';

    public function advice(): string
    {
        return match ($this) {
            self::None => __('Online, everything works.'),
            self::HomeCable => __('Check the cable to this home first. Others on the same box are online.'),
            self::SomeHomes => __('The box works. Check the cable of each home that is offline.'),
            self::Box => __('Everyone is offline. Check this box or its cable.'),
            self::Zone => __('Nobody in this zone is online. Check the zone\'s router and power first.'),
            self::Alone => __('Nobody else on this box to compare with. Check the home\'s power and router, then the cable.'),
            self::NoBox => __('Offline. Check the home\'s power and router. Add their fiber box to see which cable to check.'),
            self::NotReported => __('Nobody here reports whether they are online, such as a static IP.'),
        };
    }

    /**
     * How each part of the line looks: ok, check, or unknown.
     *
     * @return array{zone: string, main: string, box: string, home: string}
     */
    public function parts(): array
    {
        [$zone, $main, $box, $home] = match ($this) {
            self::None => ['ok', 'ok', 'ok', 'ok'],
            self::HomeCable, self::SomeHomes => ['ok', 'ok', 'ok', 'check'],
            self::Box => ['ok', 'check', 'check', 'unknown'],
            self::Zone => ['check', 'unknown', 'unknown', 'unknown'],
            self::Alone => ['ok', 'unknown', 'unknown', 'check'],
            self::NoBox => ['ok', 'unknown', 'unknown', 'unknown'],
            self::NotReported => ['unknown', 'unknown', 'unknown', 'unknown'],
        };

        return ['zone' => $zone, 'main' => $main, 'box' => $box, 'home' => $home];
    }

    /**
     * Every case in words, for a page that shows many lines.
     *
     * @return array<string, array{advice: string, parts: array<string, string>}>
     */
    public static function guide(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $fault) => ['advice' => $fault->advice(), 'parts' => $fault->parts()], self::cases()));
    }
}

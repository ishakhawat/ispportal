<?php

namespace App\Enums;

/**
 * How the portal and a router reach each other.
 */
enum RouterConnection: string
{
    case Lan = 'lan';
    case WireGuard = 'wireguard';
    case PublicIp = 'public';

    public function label(): string
    {
        return match ($this) {
            self::Lan => 'Same network',
            self::WireGuard => 'WireGuard VPN',
            self::PublicIp => 'Public IP',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Lan => 'Server and router share a private network.',
            self::WireGuard => 'They are in different places. Safest over the internet.',
            self::PublicIp => 'Only when a VPN is not possible.',
        };
    }

    /**
     * What this way still needs from Network settings before its commands can be written.
     *
     * @param  array<string, mixed>  $network  the settings of SettingGroup::Network
     * @return list<string>
     */
    public function missingSettings(array $network): array
    {
        $needed = match ($this) {
            self::Lan => ['portal_address' => 'Portal private IP'],
            self::WireGuard => ['public_address' => 'Public IP', 'wireguard_address' => 'WireGuard address', 'wireguard_public_key' => 'WireGuard public key'],
            self::PublicIp => ['public_address' => 'Public IP'],
        };

        return array_values(array_filter($needed, fn (string $key) => blank($network[$key]), ARRAY_FILTER_USE_KEY));
    }

    /**
     * The portal's address as the router sees it.
     *
     * @param  array<string, mixed>  $network
     */
    public function portalAddress(array $network): string
    {
        return (string) match ($this) {
            self::Lan => $network['portal_address'],
            self::WireGuard => strtok((string) $network['wireguard_address'], '/'),
            self::PublicIp => $network['public_address'],
        };
    }

    /**
     * shortcut: over a VPN or public IP, FreeRADIUS runs on the portal's own server; give it its own address here once it moves to another.
     *
     * @param  array<string, mixed>  $network
     */
    public function radiusAddress(array $network): string
    {
        return $this === self::Lan && filled($network['radius_address']) ? $network['radius_address'] : $this->portalAddress($network);
    }
}

<?php

namespace Database\Factories;

use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Models\Package;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Package>
 */
class PackageFactory extends Factory
{
    public function definition(): array
    {
        $mbps = fake()->randomElement([10, 15, 20, 40]);

        return [
            'name' => "Home {$mbps}M ".fake()->unique()->numberBetween(1, 9999),
            'type' => PackageType::Home,
            'status' => PackageStatus::Active,
            'download_kbps' => $mbps * 1000,
            'upload_kbps' => $mbps * 1000,
            'price' => $mbps * 5000,
            'self_upgrade' => true,
        ];
    }
}

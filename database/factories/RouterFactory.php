<?php

namespace Database\Factories;

use App\Models\Pop;
use App\Models\Router;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Router>
 */
class RouterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pop_id' => Pop::factory(),
            'name' => 'NAS-'.fake()->unique()->numberBetween(1, 999),
            // TEST-NET-1 (RFC 5737): never a real router.
            'host' => '192.0.2.'.fake()->unique()->numberBetween(1, 254),
            'port' => 443,
            'api' => 'rest',
            'username' => 'portal',
            'password' => 'router-pass',
            'radius_secret' => Str::random(32),
            'verify_tls' => false,
            // A throwaway certificate, so the portal already knows this router.
            'certificate' => file_get_contents(__DIR__.'/router.pem'),
        ];
    }
}

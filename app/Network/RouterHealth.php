<?php

namespace App\Network;

/**
 * What a health check reads from a router.
 */
final readonly class RouterHealth
{
    public function __construct(
        public ?string $version,
        public ?string $model,
        public int $cpuLoad,
        public int $sessions,
    ) {}
}

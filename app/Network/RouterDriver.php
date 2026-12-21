<?php

namespace App\Network;

use App\Models\Router;

/**
 * Talks to one kind of router. Every value it sends comes from validated model
 * fields, never from free text. Failures throw RouterError with a message staff
 * can act on.
 */
interface RouterDriver
{
    /** @throws RouterError */
    public function health(Router $router): RouterHealth;

    /**
     * Ends the PPPoE sessions of this username; the customer's router dials again.
     * Returns false when the username had no session on this router.
     *
     * @throws RouterError
     */
    public function kick(Router $router, string $username): bool;
}

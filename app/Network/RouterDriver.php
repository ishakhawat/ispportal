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

    /**
     * The speed a customer's queue is passing right now, in bits per second, or
     * null when there is no such queue (the customer is not online here).
     * RADIUS-made PPPoE queues are named "<pppoe-USERNAME>".
     *
     * @return array{upload: int, download: int}|null
     *
     * @throws RouterError
     */
    public function queueRate(Router $router, string $queue): ?array;

    /**
     * A port's state and byte counters since the router started, or null when the
     * router has no port of this name.
     *
     * @return array{running: bool, rx: int, tx: int}|null
     *
     * @throws RouterError
     */
    public function port(Router $router, string $interface): ?array;

    /**
     * Ends the DHCP lease of this MAC; the customer's router asks again.
     * Returns false when the MAC had no lease on this router.
     *
     * @throws RouterError
     */
    public function endLease(Router $router, string $mac): bool;

    /**
     * Sets the DNS servers customers get, on every PPP profile and DHCP network.
     *
     * @param  list<string>  $servers
     *
     * @throws RouterError
     */
    public function setDns(Router $router, array $servers): void;

    /**
     * Why customers' logins would not go to the RADIUS server at this address, or
     * null when the router is set to use it.
     *
     * @throws RouterError
     */
    public function radiusProblem(Router $router, string $server): ?string;

    /**
     * The router's own PPP logins (secrets), for importing customers. A password
     * is blank unless the portal's user group has the sensitive policy.
     *
     * @return list<array{name: string, password: string, profile: string, comment: string, disabled: bool}>
     *
     * @throws RouterError
     */
    public function secrets(Router $router): array;
}

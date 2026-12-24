<?php

namespace App\Network;

use App\Enums\RouterConnection;
use App\Models\Router;
use RuntimeException;

/**
 * A router could not be reached or refused a command. The message is shown to staff.
 */
class RouterError extends RuntimeException
{
    public static function unreachable(Router $router): self
    {
        return new self(match ($router->connection) {
            RouterConnection::WireGuard => __('No answer from the router at :host. Check that it has power and that its WireGuard block is on the server.', ['host' => $router->host]),
            RouterConnection::PublicIp => __('No answer from the router at :host. Check that it has power and that its firewall lets this server in.', ['host' => $router->host]),
            RouterConnection::Lan => __('No answer from the router at :host. Check its power, its link, and that its firewall lets the portal in.', ['host' => $router->host]),
        });
    }

    public static function changedCertificate(): self
    {
        return new self(__('The router shows a different certificate than before, so no password was sent. If someone made a new one on the router, turn on "The router has a new certificate" in Edit. If not, another device may be pretending to be it.'));
    }

    public static function unknownCertificate(): self
    {
        return new self(__('The router\'s certificate is not saved yet. Press Check first.'));
    }
}

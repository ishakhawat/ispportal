<?php

namespace App\Network;

use App\Models\Router;

/**
 * Opens encrypted connections to routers and reads the certificate they show.
 */
class RouterTls
{
    /**
     * An open connection on which nothing was sent yet.
     *
     * @return array{0: resource, 1: string} the socket and the router's certificate (PEM)
     *
     * @throws RouterError
     */
    public function connect(Router $router): array
    {
        // A self-signed certificate is let through here; open() then compares it with the saved one.
        $context = stream_context_create(['ssl' => [
            'verify_peer' => $router->verify_tls,
            'verify_peer_name' => $router->verify_tls,
            'allow_self_signed' => ! $router->verify_tls,
            'capture_peer_cert' => true,
        ]]);
        $socket = @stream_socket_client("tls://{$router->host}:{$router->port}", $code, $message, 3, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            throw RouterError::unreachable($router);
        }

        openssl_x509_export(stream_context_get_params($socket)['options']['ssl']['peer_certificate'], $certificate);

        return [$socket, $certificate];
    }

    /**
     * The same, but only to the router whose certificate is saved, or trusted by its issuer.
     *
     * @return resource
     *
     * @throws RouterError
     */
    public function open(Router $router)
    {
        if (! $router->verify_tls && $router->certificate === null) {
            throw RouterError::unknownCertificate();
        }

        [$socket, $certificate] = $this->connect($router);

        if (! $router->verify_tls && ! hash_equals((string) $router->fingerprint(), (string) openssl_x509_fingerprint($certificate, 'sha256'))) {
            fclose($socket);

            throw RouterError::changedCertificate();
        }

        return $socket;
    }

    /** @throws RouterError */
    public function certificate(Router $router): string
    {
        [$socket, $certificate] = $this->connect($router);
        fclose($socket);

        return $certificate;
    }
}

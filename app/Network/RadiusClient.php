<?php

namespace App\Network;

use App\Models\Router;

/**
 * Sends RFC 5176 Change-of-Authorization and Disconnect requests to a router
 * (MikroTik: /radius incoming accept=yes, UDP 3799), signed with its RADIUS secret.
 */
class RadiusClient
{
    public const DISCONNECT = 40;

    public const COA = 43;

    private const ACK = [self::DISCONNECT => 41, self::COA => 44];

    private const NAK = [self::DISCONNECT => 42, self::COA => 45];

    private const USER_NAME = 1;

    private const ACCT_SESSION_ID = 44;

    private const VENDOR_SPECIFIC = 26;

    private const MIKROTIK = 14988;

    private const MIKROTIK_RATE_LIMIT = 8;

    /** Changes a live session's speed. */
    public function changeSpeed(Router $router, string $username, string $sessionId, string $rateLimit): RadiusReply
    {
        return $this->send($router, self::COA, [
            ...$this->session($username, $sessionId),
            $this->vendor(self::MIKROTIK_RATE_LIMIT, $rateLimit),
        ]);
    }

    /** Ends a live session; the customer's router dials again if it still may. */
    public function disconnect(Router $router, string $username, string $sessionId): RadiusReply
    {
        return $this->send($router, self::DISCONNECT, $this->session($username, $sessionId));
    }

    /**
     * The request bytes: code, identifier, length, authenticator, attributes.
     * Request Authenticator = MD5(code + id + length + 16 zero bytes + attributes + secret).
     *
     * @param  list<string>  $attributes  encoded attributes
     */
    public function packet(int $code, int $id, array $attributes, string $secret): string
    {
        $body = implode('', $attributes);
        $header = chr($code).chr($id).pack('n', 20 + strlen($body));

        return $header.md5($header.str_repeat("\0", 16).$body.$secret, true).$body;
    }

    /**
     * Reads a router's answer to $request. A reply with the wrong identifier or
     * a bad Response Authenticator counts as no answer.
     */
    public function reply(string $request, string $response, string $secret): RadiusReply
    {
        $length = strlen($response) >= 20 ? ord($response[2]) << 8 | ord($response[3]) : 0;

        if ($length < 20 || $length > strlen($response) || $response[1] !== $request[1]) {
            return RadiusReply::NoAnswer;
        }

        $expected = md5(substr($response, 0, 4).substr($request, 4, 16).substr($response, 20, $length - 20).$secret, true);

        if (! hash_equals($expected, substr($response, 4, 16))) {
            return RadiusReply::NoAnswer;
        }

        return match (ord($response[0])) {
            self::ACK[ord($request[0])] => RadiusReply::Ack,
            self::NAK[ord($request[0])] => RadiusReply::Nak,
            default => RadiusReply::NoAnswer,
        };
    }

    /**
     * @param  list<string>  $attributes
     */
    protected function send(Router $router, int $code, array $attributes): RadiusReply
    {
        $request = $this->packet($code, random_int(0, 255), $attributes, $router->radius_secret);
        $socket = @stream_socket_client("udp://{$router->host}:3799", $errorCode, $errorMessage, 2);

        if ($socket === false) {
            return RadiusReply::NoAnswer;
        }

        try {
            stream_set_timeout($socket, 2);
            fwrite($socket, $request);
            $response = fread($socket, 4096);

            return $response === false || $response === '' ? RadiusReply::NoAnswer : $this->reply($request, $response, $router->radius_secret);
        } finally {
            fclose($socket);
        }
    }

    /** @return list<string> */
    private function session(string $username, string $sessionId): array
    {
        return [$this->attribute(self::USER_NAME, $username), $this->attribute(self::ACCT_SESSION_ID, $sessionId)];
    }

    private function attribute(int $type, string $value): string
    {
        // Values come from validated usernames, RADIUS session ids and BuildRateLimit: all well under 253 bytes.
        return chr($type).chr(2 + strlen($value)).$value;
    }

    private function vendor(int $type, string $value): string
    {
        return $this->attribute(self::VENDOR_SPECIFIC, pack('N', self::MIKROTIK).chr($type).chr(2 + strlen($value)).$value);
    }
}

<?php

namespace App\Network;

use App\Models\Router;

/**
 * RouterOS v6 API over TLS (service api-ssl, port 8729).
 * A sentence is a list of length-prefixed words ending in an empty word.
 */
class ApiDriver extends RouterOsDriver
{
    /** @var array<int, resource> open, signed-in connections by router id */
    private array $connections = [];

    public function __construct(private RouterTls $tls) {}

    public function __destruct()
    {
        array_map(fclose(...), $this->connections);
    }

    protected function row(Router $router, string $path): array
    {
        return $this->talk($router, ["/{$path}/print"])[0][0] ?? [];
    }

    protected function print(Router $router, string $path, array $where, array $fields): array
    {
        $words = ["/{$path}/print", '=.proplist='.implode(',', $fields)];

        foreach ($where as $field => $value) {
            $words[] = "?{$field}={$value}";
        }

        return $this->talk($router, $words)[0];
    }

    protected function run(Router $router, string $path, string $command, array $args): void
    {
        $words = ["/{$path}/{$command}"];

        foreach ($args as $field => $value) {
            $words[] = "={$field}={$value}";
        }

        $this->talk($router, $words);
    }

    protected function count(Router $router, string $path): int
    {
        return (int) ($this->talk($router, ["/{$path}/print", '=count-only='])[1]['ret'] ?? 0);
    }

    /**
     * Opens the TLS connection. Tests replace it with a local socket.
     *
     * @return resource
     */
    protected function open(Router $router)
    {
        $socket = $this->tls->open($router);
        stream_set_timeout($socket, 8);

        return $socket;
    }

    /** @return resource */
    private function connection(Router $router)
    {
        if (! isset($this->connections[$router->id])) {
            $this->connections[$router->id] = $this->open($router);

            try {
                // shortcut: only the login of RouterOS 6.43 and later; older versions are long out of support.
                $this->talk($router, ['/login', "=name={$router->username}", "=password={$router->password}"]);
            } catch (RouterError $e) {
                fclose($this->connections[$router->id]);
                unset($this->connections[$router->id]);

                throw $e;
            }
        }

        return $this->connections[$router->id];
    }

    /**
     * Sends one sentence and reads the answer.
     *
     * @param  list<string>  $words
     * @return array{0: list<array<string, string>>, 1: array<string, string>} the !re rows and the !done words
     */
    private function talk(Router $router, array $words): array
    {
        $socket = $this->connection($router);
        // On a broken connection the read below says so.
        @fwrite($socket, implode('', array_map(fn (string $word) => $this->length(strlen($word)).$word, $words))."\0");

        $rows = [];

        while (true) {
            [$type, $attributes] = $this->sentence($socket);

            if ($type === '!re') {
                $rows[] = $attributes;
            } elseif ($type === '!done') {
                return [$rows, $attributes];
            } elseif ($type === '!trap' || $type === '!fatal') {
                throw new RouterError($type === '!trap' && $words[0] === '/login'
                    ? __('The router refused the username or password.')
                    : __('The router refused the command: :message', ['message' => $attributes['message'] ?? $type]));
            }
        }
    }

    /**
     * @param  resource  $socket
     * @return array{0: string, 1: array<string, string>}
     */
    private function sentence($socket): array
    {
        $type = '';
        $attributes = [];

        while (($word = $this->read($socket, $this->readLength($socket))) !== '') {
            if ($type === '') {
                $type = $word;
            } elseif (str_starts_with($word, '=')) {
                [$key, $value] = explode('=', substr($word, 1), 2) + [1 => ''];
                $attributes[$key] = $value;
            }
        }

        return [$type, $attributes];
    }

    /** @param resource $socket */
    private function readLength($socket): int
    {
        $first = ord($this->read($socket, 1));

        return match (true) {
            $first < 0x80 => $first,
            $first < 0xC0 => (($first & 0x3F) << 8) | ord($this->read($socket, 1)),
            $first < 0xE0 => (($first & 0x1F) << 16) | $this->number($this->read($socket, 2)),
            $first < 0xF0 => (($first & 0x0F) << 24) | $this->number($this->read($socket, 3)),
            default => $this->number($this->read($socket, 4)),
        };
    }

    private function length(int $length): string
    {
        return match (true) {
            $length < 0x80 => chr($length),
            $length < 0x4000 => pack('n', $length | 0x8000),
            $length < 0x200000 => substr(pack('N', $length | 0xC00000), 1),
            $length < 0x10000000 => pack('N', $length | 0xE0000000),
            default => "\xF0".pack('N', $length),
        };
    }

    private function number(string $bytes): int
    {
        return array_reduce(str_split($bytes), fn (int $carry, string $byte) => ($carry << 8) | ord($byte), 0);
    }

    /** @param resource $socket */
    private function read($socket, int $length): string
    {
        $data = '';

        while (($missing = $length - strlen($data)) > 0) {
            $chunk = fread($socket, $missing);

            if ($chunk === false || $chunk === '') {
                throw new RouterError(__('The router stopped answering.'));
            }

            $data .= $chunk;
        }

        return $data;
    }
}

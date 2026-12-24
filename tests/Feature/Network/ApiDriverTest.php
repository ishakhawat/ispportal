<?php

namespace Tests\Feature\Network;

use App\Models\Router;
use App\Network\ApiDriver;
use App\Network\RouterError;
use Tests\TestCase;

class ApiDriverTest extends TestCase
{
    /** @var resource the router's end of the socket */
    private $router;

    public function test_health_signs_in_and_reads_the_resource_and_session_count()
    {
        $driver = $this->driverAnswering(
            ['!done'],
            ['!re', '=version=6.49.10 (long-term)', '=board-name=CCR1036-8G-2S+', '=cpu-load=12'],
            ['!done'],
            ['!done', '=ret=1342'],
        );

        $health = $driver->health($this->routerModel());

        $this->assertSame(['6.49.10', 'CCR1036-8G-2S+', 12, 1342], [$health->version, $health->model, $health->cpuLoad, $health->sessions]);
        $this->assertSame([
            ['/login', '=name=portal', '=password=router-pass'],
            ['/system/resource/print'],
            ['/ppp/active/print', '=count-only='],
        ], $this->sent());
    }

    public function test_kick_removes_each_matching_session_and_long_words_keep_their_length()
    {
        $long = str_repeat('x', 200); // needs the two-byte length prefix
        $driver = $this->driverAnswering(['!done'], ['!re', '=.id=*1A'], ['!done'], ['!done']);

        $this->assertTrue($driver->kick($this->routerModel(), $long));
        $this->assertSame([
            ['/login', '=name=portal', '=password=router-pass'],
            ['/ppp/active/print', '=.proplist=.id', "?name={$long}"],
            ['/ppp/active/remove', '=.id=*1A'],
        ], $this->sent());
    }

    public function test_a_refused_login_is_a_router_error()
    {
        $driver = $this->driverAnswering(['!trap', '=message=invalid user name or password (6)'], ['!done']);

        $this->expectExceptionObject(new RouterError('The router refused the username or password.'));

        $driver->health($this->routerModel());
    }

    public function test_a_connection_that_breaks_at_sign_in_is_not_called_a_wrong_password()
    {
        $driver = $this->driverAnswering();
        fclose($this->router);

        $this->expectExceptionObject(new RouterError('The router stopped answering.'));

        $driver->health($this->routerModel());
    }

    /**
     * A driver whose connection is a local socket that already holds the router's answers.
     *
     * @param  list<string>  ...$sentences
     */
    private function driverAnswering(array ...$sentences): ApiDriver
    {
        [$portal, $this->router] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

        foreach ($sentences as $words) {
            fwrite($this->router, implode('', array_map($this->word(...), $words))."\0");
        }

        return new class($portal) extends ApiDriver
        {
            /** @param resource $socket */
            public function __construct(private $socket) {}

            protected function open(Router $router)
            {
                return $this->socket;
            }
        };
    }

    private function word(string $word): string
    {
        $length = strlen($word);

        return ($length < 0x80 ? chr($length) : pack('n', $length | 0x8000)).$word;
    }

    private function routerModel(): Router
    {
        $router = new Router(['host' => '10.0.1.1', 'port' => 8729, 'username' => 'portal', 'password' => 'router-pass']);
        $router->id = 1;

        return $router;
    }

    /**
     * What the driver sent, as sentences of words.
     *
     * @return list<list<string>>
     */
    private function sent(): array
    {
        stream_set_blocking($this->router, false);
        $data = (string) stream_get_contents($this->router);
        $sentences = [];
        $words = [];

        for ($i = 0; $i < strlen($data);) {
            $length = ord($data[$i++]);

            if ($length >= 0x80) {
                $length = (($length & 0x3F) << 8) | ord($data[$i++]);
            }

            if ($length === 0) {
                $sentences[] = $words;
                $words = [];

                continue;
            }

            $words[] = substr($data, $i, $length);
            $i += $length;
        }

        return $sentences;
    }
}

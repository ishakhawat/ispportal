<?php

namespace Tests\Feature\Network;

use App\Jobs\UpdateLiveSessions;
use App\Models\Router;
use App\Network\RadiusClient;
use App\Network\RadiusReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

class LiveSessionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_speed_change_carries_mikrotik_rate_limit_as_a_vendor_attribute()
    {
        $client = new class extends RadiusClient
        {
            /** @var list<int|string> */
            public array $sent = [];

            protected function send(Router $router, int $code, array $attributes): RadiusReply
            {
                $this->sent = [$code, ...$attributes];

                return RadiusReply::Ack;
            }
        };

        $client->changeSpeed(new Router, 'rahim', '81a00004', '20M/40M');

        $this->assertSame([
            43,
            "\x01\x07rahim",
            "\x2c\x0a81a00004",
            // Vendor-Specific: MikroTik (14988 = 0x3A8C), attribute 8, "20M/40M".
            "\x1a\x0f\x00\x00\x3a\x8c\x08\x0920M/40M",
        ], $client->sent);
    }

    public function test_requests_are_signed_and_only_a_correctly_signed_answer_counts()
    {
        $client = new RadiusClient;
        $request = $client->packet(RadiusClient::COA, 7, ["\x01\x07rahim"], 'shared-secret');

        $this->assertSame([43, 7, 27], [ord($request[0]), ord($request[1]), unpack('n', substr($request, 2, 2))[1]]);
        $this->assertSame(md5(substr($request, 0, 4).str_repeat("\0", 16)."\x01\x07rahim".'shared-secret', true), substr($request, 4, 16));

        $answer = fn (int $code, string $secret, int $id = 7) => chr($code).chr($id).pack('n', 20)
            .md5(chr($code).chr($id).pack('n', 20).substr($request, 4, 16).$secret, true);

        $this->assertSame(RadiusReply::Ack, $client->reply($request, $answer(44, 'shared-secret'), 'shared-secret'));
        $this->assertSame(RadiusReply::Nak, $client->reply($request, $answer(45, 'shared-secret'), 'shared-secret'));
        $this->assertSame(RadiusReply::NoAnswer, $client->reply($request, $answer(44, 'guessed'), 'shared-secret'));
        $this->assertSame(RadiusReply::NoAnswer, $client->reply($request, $answer(44, 'shared-secret', id: 8), 'shared-secret'));
    }

    public function test_online_sessions_get_the_change_on_the_router_they_are_on()
    {
        $router = Router::factory()->create(['host' => '10.0.1.1']);
        $this->onlineSession('rahim', '10.0.1.1', 'A1');
        $this->onlineSession('rahim', '10.0.9.9', 'B1'); // a router the portal does not know
        $this->onlineSession('karim', '10.0.1.1', 'C1');
        $this->onlineSession('rahim', '10.0.1.1', 'OLD', stopped: true);

        $this->mock(RadiusClient::class, function (MockInterface $mock) use ($router) {
            $mock->expects('changeSpeed')
                ->withArgs(fn (Router $to, string $username, string $session, string $rate) => $to->is($router) && [$username, $session, $rate] === ['rahim', 'A1', '30M/60M'])
                ->andReturn(RadiusReply::Ack);
            $mock->expects('disconnect')->never();
        });

        (new UpdateLiveSessions(['rahim'], '30M/60M'))->handle(app(RadiusClient::class));
    }

    public function test_a_router_that_does_not_answer_is_not_asked_again_in_the_same_run()
    {
        Router::factory()->create(['host' => '10.0.1.1']);
        $this->onlineSession('rahim', '10.0.1.1', 'A1');
        $this->onlineSession('karim', '10.0.1.1', 'C1');

        $this->mock(RadiusClient::class, function (MockInterface $mock) {
            $mock->expects('disconnect')->once()->andReturn(RadiusReply::NoAnswer);
        });

        (new UpdateLiveSessions(['rahim', 'karim'], null))->handle(app(RadiusClient::class));
    }

    private function onlineSession(string $username, string $nas, string $id, bool $stopped = false): void
    {
        DB::table('radacct')->insert([
            'acctsessionid' => $id,
            'acctuniqueid' => md5($id.$nas),
            'username' => $username,
            'nasipaddress' => $nas,
            'acctstarttime' => now(),
            'acctstoptime' => $stopped ? now() : null,
        ]);
    }
}

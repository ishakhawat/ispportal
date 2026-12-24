<?php

namespace Tests\Feature\Network;

use App\Enums\RouterApi;
use App\Models\Router;
use App\Network\ApiDriver;
use App\Network\RestDriver;
use App\Network\RouterError;
use App\Network\RouterTls;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Against a real TLS server on this machine: the password goes only to the router whose
 * certificate is saved.
 */
class RouterTlsTest extends TestCase
{
    private Process $server;

    private string $folder;

    private int $port;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().'/router-tls-'.bin2hex(random_bytes(6));
        mkdir($this->folder, 0700);
        $this->port = $this->freePort();
        $this->makeCertificate("{$this->folder}/router.pem");
        // Answers every connection like a REST router and writes down what it was sent.
        file_put_contents("{$this->folder}/server.php", <<<'PHP'
            <?php
            [, $port, $folder] = $argv;
            $server = stream_socket_server("tls://127.0.0.1:{$port}", $code, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, stream_context_create(['ssl' => ['local_cert' => "{$folder}/router.pem"]]));
            touch("{$folder}/ready");
            while (true) {
                if (! ($client = @stream_socket_accept($server, 30))) {
                    continue;
                }
                stream_set_timeout($client, 1);
                $sent = fread($client, 8192);
                file_put_contents("{$folder}/sent", $sent, FILE_APPEND);
                $body = str_contains($sent, 'ppp/active') ? '[]' : '{"cpu-load":"12","version":"7.20 (stable)"}';
                fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: ".strlen($body)."\r\nConnection: close\r\n\r\n{$body}");
                fclose($client);
            }
            PHP);
        $this->server = new Process([PHP_BINARY, "{$this->folder}/server.php", (string) $this->port, $this->folder]);
        $this->server->start();

        for ($i = 0; $i < 100 && ! file_exists("{$this->folder}/ready"); $i++) {
            usleep(50_000);
        }
    }

    protected function tearDown(): void
    {
        $this->server->stop(0);
        array_map(unlink(...), glob("{$this->folder}/*") ?: []);
        rmdir($this->folder);

        parent::tearDown();
    }

    public function test_the_router_with_the_saved_certificate_gets_the_password()
    {
        $router = $this->router(RouterApi::Rest);
        $router->certificate = app(RouterTls::class)->certificate($router);

        $this->assertSame([12, '7.20'], [app(RestDriver::class)->health($router)->cpuLoad, app(RestDriver::class)->health($router)->version]);
        $this->assertStringContainsString(base64_encode('portal:router-pass'), $this->sent());
    }

    #[TestWith([RouterApi::Rest])]
    #[TestWith([RouterApi::Api])]
    public function test_another_certificate_never_gets_the_password(RouterApi $api)
    {
        $this->makeCertificate("{$this->folder}/other.pem");
        $router = $this->router($api);
        openssl_x509_export((string) file_get_contents("{$this->folder}/other.pem"), $other);
        $router->certificate = $other;

        try {
            app($api === RouterApi::Rest ? RestDriver::class : ApiDriver::class)->health($router);
            $this->fail('The router was believed.');
        } catch (RouterError $e) {
            $this->assertSame(RouterError::changedCertificate()->getMessage(), $e->getMessage());
        }

        $this->assertStringNotContainsString('router-pass', $this->sent());
        $this->assertStringNotContainsString(base64_encode('portal:router-pass'), $this->sent());
    }

    #[TestWith([RouterApi::Rest])]
    #[TestWith([RouterApi::Api])]
    public function test_a_router_not_seen_before_gets_nothing(RouterApi $api)
    {
        $this->expectExceptionObject(RouterError::unknownCertificate());

        app($api === RouterApi::Rest ? RestDriver::class : ApiDriver::class)->health($this->router($api));
    }

    private function router(RouterApi $api): Router
    {
        $router = new Router(['host' => '127.0.0.1', 'port' => $this->port, 'api' => $api, 'username' => 'portal', 'password' => 'router-pass', 'verify_tls' => false]);
        $router->id = 1;

        return $router;
    }

    private function sent(): string
    {
        usleep(200_000);

        return (string) @file_get_contents("{$this->folder}/sent");
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) str((string) stream_socket_get_name($socket, false))->afterLast(':')->value();
        fclose($socket);

        return $port;
    }

    private function makeCertificate(string $file): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => 'portal-api'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 1), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($file, $certificate.$private);
    }
}

<?php

namespace Tests\Feature\Backup;

use App\Support\Backups;
use App\Support\EncryptedArchive;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $key;

    private bool $hasTables = false;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = (string) getenv('PATH');
        $this->key = random_bytes(32);
        config(['backup.key' => base64_encode($this->key), 'backup.keep_days' => 30]);
        Storage::fake('backups');
        $this->travelTo('2026-12-22 20:30:00');
    }

    public function test_what_goes_in_comes_out_and_nothing_readable_is_stored()
    {
        // Random bytes do not compress, so this spans many chunks.
        $plain = 'secret customer '.random_bytes(300_000).str_repeat('0', 200_000);
        $stored = $this->archive($plain);

        $this->assertStringNotContainsString('secret customer', $stored);
        $this->assertSame($plain, $this->open($stored));
        $this->assertSame('', $this->open($this->archive('')));
    }

    public function test_a_changed_cut_or_extended_backup_or_another_key_does_not_open()
    {
        $stored = $this->archive(random_bytes(200_000));
        $changed = $stored;
        $changed[100_000] = $changed[100_000] ^ "\x01";

        foreach ([
            'changed' => $changed,
            'last chunk missing' => substr($stored, 0, 24 + 2 * (65536 + 17)),
            'cut in a chunk' => substr($stored, 0, -10),
            'extended' => $stored.str_repeat('x', 40),
            'empty' => '',
        ] as $case => $bytes) {
            $this->assertNotNull($this->failure(fn () => $this->open($bytes)), $case);
        }

        $this->assertNotNull($this->failure(fn () => $this->open($stored, random_bytes(32))));
    }

    public function test_a_backup_is_stored_encrypted_and_only_old_ones_are_deleted()
    {
        $this->useMysql();
        $this->mysqldump('echo "CREATE TABLE customers; signed in with $MYSQL_PWD; arguments $*"');
        $disk = Storage::disk('backups');
        array_map(fn (string $file) => $disk->put($file, 'x'), ['2026-11-01-203000-database.sql.gz.enc', '2026-12-01-203000-files.tar.gz.enc', 'notes.txt']);

        $this->artisan('backup:run')->assertSuccessful();

        $this->assertEqualsCanonicalizing(
            ['2026-12-01-203000-files.tar.gz.enc', '2026-12-22-203000-database.sql.gz.enc', '2026-12-22-203000-files.tar.gz.enc', 'notes.txt'],
            $disk->files(),
        );
        [$dump, $arguments] = explode('arguments', $this->open((string) $disk->get('2026-12-22-203000-database.sql.gz.enc')));
        $this->assertStringContainsString('CREATE TABLE customers; signed in with db-secret', $dump);
        // Every user of the server can list the arguments, so the password must not be one.
        $this->assertStringNotContainsString('db-secret', $arguments);
        $this->assertSame(now()->timestamp, Cache::get(Backups::LAST));
    }

    public function test_a_failed_dump_stores_nothing_and_deletes_nothing()
    {
        $this->useMysql();
        $this->mysqldump('echo "half a dump"; echo "Access denied" >&2; exit 2');
        Storage::disk('backups')->put('2026-11-01-203000-database.sql.gz.enc', 'x');

        $this->assertStringContainsString('Access denied', (string) $this->failure(fn () => $this->artisan('backup:run')->run()));
        $this->assertSame(['2026-11-01-203000-database.sql.gz.enc'], Storage::disk('backups')->files());
        $this->assertNull(Cache::get(Backups::LAST));

        $this->mysqldump('exit 0');
        $this->assertStringContainsString('printed nothing', (string) $this->failure(fn () => $this->artisan('backup:run')->run()));

        config(['backup.key' => 'too short']);
        $this->assertStringContainsString('BACKUP_KEY', (string) $this->failure(fn () => $this->artisan('backup:run')->run()));
    }

    public function test_a_restore_needs_an_empty_database_and_an_undamaged_backup()
    {
        Process::fake();
        Storage::disk('backups')->put('good-database.sql.gz.enc', $this->archive('CREATE TABLE customers'));
        Storage::disk('backups')->put('bad-database.sql.gz.enc', substr($this->archive('CREATE TABLE customers'), 0, -5));

        $this->useMysql();
        $this->hasTables = true;
        $this->assertStringContainsString('already has tables', (string) $this->failure(fn () => $this->artisan('backup:restore', ['name' => 'good', '--database' => 'live'])->run()));

        $this->hasTables = false;
        $this->assertNotNull($this->failure(fn () => $this->artisan('backup:restore', ['name' => 'bad', '--database' => 'empty'])->run()));
        Process::assertNothingRan();

        $this->artisan('backup:restore', ['name' => 'good', '--database' => 'empty'])->assertSuccessful();
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'mysql' && end($process->command) === 'empty');
    }

    public function test_a_full_restore_puts_files_back_but_never_over_existing_ones()
    {
        Process::fake();
        $this->useMysql();
        Storage::disk('backups')->put('good-database.sql.gz.enc', $this->archive('CREATE TABLE customers'));
        Storage::disk('backups')->put('good-files.tar.gz.enc', $this->archive('photos'));
        $storage = Storage::fake('server');
        $this->app->useStoragePath($storage->path(''));

        $storage->put('app/private/kyc/photo.enc', 'x');
        $this->assertStringContainsString('already has files', (string) $this->failure(fn () => $this->artisan('backup:restore', ['name' => 'good'])->run()));
        Process::assertNothingRan();

        $storage->delete('app/private/kyc/photo.enc');
        $this->artisan('backup:restore', ['name' => 'good'])->assertSuccessful();
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'mysql' && end($process->command) === 'live');
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'tar');
    }

    public function test_the_dashboard_of_a_live_system_warns_when_the_scheduler_or_backups_stop()
    {
        $owner = $this->staffWithRole('Owner');
        $this->app['env'] = 'production';

        $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('attention.0.title', 'Automatic work has stopped')
            ->where('attention.1.title', 'No backup in the last day'));

        Cache::forever('schedule:last', now()->timestamp);
        Cache::forever(Backups::LAST, now()->subHours(20)->timestamp);

        $this->actingAs($owner)->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('attention', 0));
    }

    protected function tearDown(): void
    {
        putenv('PATH='.$this->path);

        parent::tearDown();
    }

    /** Puts a stand-in for mysqldump first in the PATH. */
    private function mysqldump(string $script): void
    {
        $folder = Storage::fake('bin')->path('');
        file_put_contents("{$folder}/mysqldump", "#!/bin/sh\n{$script}\n");
        chmod("{$folder}/mysqldump", 0755);
        putenv("PATH={$folder}:{$this->path}");
    }

    /** The tests run on sqlite; one query and the login come from a stand-in for MySQL. */
    private function useMysql(): void
    {
        $connection = \Mockery::mock(Connection::class);
        $connection->shouldReceive('getDriverName')->andReturn('mysql');
        $connection->shouldReceive('getDatabaseName')->andReturn('live');
        $connection->shouldReceive('getConfig')->andReturnUsing(fn (string $key) => ['host' => '127.0.0.1', 'port' => 3306, 'username' => 'portal', 'password' => 'db-secret'][$key] ?? null);
        $connection->shouldReceive('table->where->exists')->andReturnUsing(fn () => $this->hasTables);
        DB::partialMock()->shouldReceive('connection')->andReturn($connection);
    }

    private function archive(string $plain): string
    {
        $stream = fopen('php://memory', 'w+b');
        $archive = new EncryptedArchive($stream, $this->key);
        array_map($archive->write(...), str_split($plain, 10_000));
        $archive->finish();
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    private function open(string $bytes, ?string $key = null): string
    {
        $stream = fopen('php://memory', 'w+b');
        fwrite($stream, $bytes);
        rewind($stream);

        return implode('', iterator_to_array(EncryptedArchive::read($stream, $key ?? $this->key), false));
    }

    private function failure(callable $run): ?string
    {
        try {
            $run();
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }
}

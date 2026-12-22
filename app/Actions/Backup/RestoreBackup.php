<?php

namespace App\Actions\Backup;

use App\Support\Backups;
use App\Support\EncryptedArchive;
use Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Puts a backup back, only where there is nothing yet: an empty database and no
 * uploaded files. It can never overwrite a working system.
 */
class RestoreBackup
{
    /**
     * @param  string|null  $database  restore only the database, into this empty one: the monthly test
     */
    public function handle(string $name, ?string $database = null): void
    {
        $connection = Backups::connection();
        $target = $database ?? (string) $connection->getDatabaseName();

        if ($connection->table('information_schema.tables')->where('table_schema', $target)->exists()) {
            throw new RuntimeException("The database {$target} already has tables. Restore into an empty one.");
        }

        if ($database === null) {
            foreach (Backups::FOLDERS as $folder) {
                if (File::isDirectory(storage_path("app/{$folder}")) && File::allFiles(storage_path("app/{$folder}")) !== []) {
                    throw new RuntimeException("storage/app/{$folder} already has files. Restore on a clean server.");
                }
            }
        }

        $parts = $database === null ? [Backups::DATABASE, Backups::FILES] : [Backups::DATABASE];

        // Read everything through once first, so a damaged backup changes nothing.
        foreach ($parts as $part) {
            foreach ($this->read($name, $part) as $ignored);
        }

        $this->pipe($name, Backups::DATABASE, ['mysql', ...Backups::login($connection), $target], Backups::environment($connection));

        if ($database === null) {
            $this->pipe($name, Backups::FILES, ['tar', '-C', storage_path('app'), '-xf', '-']);
        }
    }

    /**
     * @param  list<string>  $command
     * @param  array<string, string>  $environment
     */
    private function pipe(string $name, string $part, array $command, array $environment = []): void
    {
        $result = Process::forever()->env($environment)->input($this->read($name, $part))->run($command);

        if ($result->failed()) {
            throw new RuntimeException("{$command[0]} failed: ".trim($result->errorOutput()));
        }
    }

    /** @return Generator<int, string> */
    private function read(string $name, string $part): Generator
    {
        $path = "{$name}-{$part}.enc";
        $stream = Backups::disk()->readStream($path) ?? throw new RuntimeException("{$path} is not on the backup disk.");

        yield from EncryptedArchive::read($stream, Backups::key());
    }
}

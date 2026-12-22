<?php

namespace App\Actions\Backup;

use App\Support\Backups;
use App\Support\EncryptedArchive;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Stores the database and the uploaded files on the backup disk, encrypted before they
 * leave this server, then deletes backups past their keep time.
 */
class CreateBackup
{
    /** @return string the backup's name, e.g. 2026-12-22-023000 */
    public function handle(): string
    {
        $name = now()->utc()->format('Y-m-d-His');
        $connection = Backups::connection();

        $this->store("{$name}-".Backups::DATABASE, [
            'mysqldump',
            ...Backups::login($connection),
            '--single-transaction', // one moment in time, without locking anyone out
            '--quick',
            '--skip-lock-tables',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            (string) $connection->getDatabaseName(),
        ], Backups::environment($connection));

        // shortcut: every night copies all uploaded files again; sync them to a versioned bucket once they pass ~20 GB.
        $this->store("{$name}-".Backups::FILES, ['tar', '-C', storage_path('app'), '--exclude=.gitignore', '-cf', '-', ...Backups::FOLDERS]);

        $this->deleteOld();
        Cache::forever(Backups::LAST, now()->timestamp);

        return $name;
    }

    /**
     * @param  list<string>  $command  prints what to store
     * @param  array<string, string>  $environment
     */
    private function store(string $part, array $command, array $environment = []): void
    {
        $file = tmpfile() ?: throw new RuntimeException('No temporary file could be made.');
        $archive = new EncryptedArchive($file, Backups::key());
        $errors = '';
        $empty = true;

        $result = Process::forever()->quietly()->env($environment)->run($command, function (string $type, string $bytes) use ($archive, &$errors, &$empty) {
            if ($type === 'out') {
                $archive->write($bytes);
                $empty = false;
            } else {
                $errors .= $bytes;
            }
        });

        if ($result->failed() || $empty) {
            throw new RuntimeException("{$command[0]} failed: ".(trim($errors) ?: 'it printed nothing.'));
        }

        $archive->finish();
        $size = fstat($file)['size'] ?? 0;
        rewind($file);

        $path = "{$part}.enc";
        $disk = Backups::disk();

        // Disks report a failed upload as false, not as an exception.
        if (! $disk->writeStream($path, $file) || $disk->size($path) !== $size) {
            throw new RuntimeException("{$path} did not reach the backup disk.");
        }
    }

    private function deleteOld(): void
    {
        $oldest = now()->utc()->subDays(max(1, config('backup.keep_days')))->format('Y-m-d-His');

        foreach (Backups::disk()->files() as $path) {
            // Only files this class named; the name starts with its time.
            if (preg_match('/^(\d{4}-\d\d-\d\d-\d{6})-(database\.sql|files\.tar)\.gz\.enc$/', $path, $match) && $match[1] < $oldest) {
                Backups::disk()->delete($path);
            }
        }
    }
}

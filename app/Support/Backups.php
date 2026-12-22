<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** What making and restoring backups share: the disk, the key and the database login. */
class Backups
{
    /** Cache key: when the last backup was stored. */
    public const LAST = 'backup:last';

    /** The parts of one backup; each is stored as "{name}-{part}.enc". */
    public const DATABASE = 'database.sql.gz';

    public const FILES = 'files.tar.gz';

    /** Uploaded files: ID and customer photos (themselves encrypted with APP_KEY) and the logo. */
    public const FOLDERS = ['private', 'public'];

    public static function disk(): Filesystem
    {
        return Storage::disk(config('backup.disk'));
    }

    public static function key(): string
    {
        $key = base64_decode((string) config('backup.key'), true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('Set BACKUP_KEY to 32 random bytes in base64: openssl rand -base64 32');
        }

        return $key;
    }

    public static function connection(): Connection
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Backups work with MySQL only.');
        }

        return $connection;
    }

    /**
     * How mysqldump and mysql sign in. The password goes in MYSQL_PWD, never in the
     * command, where every user of the server could read it.
     *
     * @return list<string>
     */
    public static function login(Connection $connection): array
    {
        $socket = (string) $connection->getConfig('unix_socket');

        return [
            ...($socket !== '' ? ["--socket={$socket}"] : ['--host='.$connection->getConfig('host'), '--port='.$connection->getConfig('port')]),
            '--user='.$connection->getConfig('username'),
            '--default-character-set=utf8mb4',
        ];
    }

    /** @return array<string, string> */
    public static function environment(Connection $connection): array
    {
        return ['MYSQL_PWD' => (string) $connection->getConfig('password')];
    }
}

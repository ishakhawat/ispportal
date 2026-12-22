<?php

return [

    /*
    | 32 random bytes in base64 (openssl rand -base64 32). Every backup is encrypted
    | with it, so keep a copy away from the servers: without it no backup opens.
    */
    'key' => env('BACKUP_KEY'),

    /*
    | The disk in config/filesystems.php backups go to. On a live system it must be
    | somewhere else than the server itself, such as "s3".
    */
    'disk' => env('BACKUP_DISK', 'backups'),

    // Older backups are deleted after a new one is stored.
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 30),

];

<?php

return [
    /*
    | Backups (Admin > Backup & Restore). A backup is a pg_dump of the main database and, when it
    | is a separate database, the Identity Vault, packed into one file and encrypted with a
    | passphrase (AES-256-GCM, key from PBKDF2-SHA256).
    |
    | disk:        Laravel disk for automatic nightly backups, e.g. "s3" set up for Cloudflare R2
    |              (AWS_ENDPOINT, AWS_BUCKET, AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY,
    |              AWS_DEFAULT_REGION=auto). Leave empty to turn automatic backups off.
    | passphrase:  Encrypts automatic backups. Keep a copy somewhere safe outside Render: without
    |              it the files cannot be opened. At least 16 characters.
    | pg_bin_path: Folder that holds pg_dump, pg_restore and psql when they are not on PATH.
    */
    'disk' => env('BACKUP_DISK'),
    'path' => 'compass-backups',
    'passphrase' => env('BACKUP_ENCRYPTION_KEY'),
    'pg_bin_path' => env('PG_BIN_PATH', ''),

    // Copies made just before a restore stay on this server's disk (and go to the disk above too).
    'local_disk' => 'local',
    'local_path' => 'backups',

    'kdf_iterations' => (int) env('BACKUP_KDF_ITERATIONS', 210000),
    'max_upload_mb' => 64,
    'timeout_seconds' => 600,

    // Kept from the COMPASS documentation: daily 30 days, weekly 3 months, monthly 1 year, yearly 5 years.
    'retention_days' => ['daily' => 30, 'weekly' => 92, 'monthly' => 366, 'yearly' => 1827],

    // Rows that are only working state are not copied (the tables themselves are).
    'skip_table_data' => ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'],
];

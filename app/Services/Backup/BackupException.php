<?php

namespace App\Services\Backup;

use RuntimeException;

/** A backup or restore problem with a reason that is safe to show an Administrator. */
class BackupException extends RuntimeException
{
    public const MESSAGES = [
        'tools_missing' => 'The PostgreSQL backup tools (pg_dump, pg_restore, psql) are not installed on this server.',
        'not_postgres' => 'Backups work only with a PostgreSQL database.',
        'dump_failed' => 'The database could not be copied. Nothing was changed.',
        'not_a_backup' => 'This file is not a COMPASS backup.',
        'wrong_passphrase' => 'The passphrase is wrong or the file is damaged.',
        'damaged' => 'The backup file is damaged or incomplete.',
        'newer_version' => 'This backup comes from a newer version of COMPASS than the one running now. Update COMPASS first.',
        'restore_failed' => 'The restore failed and was rolled back. The data is as it was before.',
        'restore_failed_recovered' => 'The restore failed part-way. COMPASS put back the copy made just before the restore.',
        'storage_failed' => 'The backup could not be saved to the backup storage.',
        'passphrase_missing' => 'Automatic backups need BACKUP_ENCRYPTION_KEY (at least 16 characters).',
    ];

    public function __construct(public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct(self::MESSAGES[$reason] ?? 'The backup operation failed.', 0, $previous);
    }
}

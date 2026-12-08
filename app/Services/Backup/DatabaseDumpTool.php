<?php

namespace App\Services\Backup;

/** Copies one database connection to a file and back. Tests swap in a fake. */
interface DatabaseDumpTool
{
    public function available(): bool;

    /** @param list<string> $skipTableData tables whose rows are not copied */
    public function dump(string $connection, string $path, array $skipTableData = []): void;

    /** Replaces everything in the connection's database with the dump, in one transaction. */
    public function restore(string $connection, string $path): void;
}

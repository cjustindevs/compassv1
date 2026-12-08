<?php

namespace Tests\Unit;

use App\Services\Backup\PostgresDumpTool;
use PHPUnit\Framework\TestCase;

/**
 * pg_dump --clean writes statements about the schema itself (for example COMMENT ON SCHEMA public).
 * Only the schema's owner may run them, and the app's database user often is not the owner, so the
 * whole restore failed and rolled back. The restore keeps every table statement and skips those.
 */
class PostgresRestoreScriptTest extends TestCase
{
    public function test_statements_about_the_schema_itself_are_skipped(): void
    {
        foreach ([
            "COMMENT ON SCHEMA public IS '';",
            'DROP SCHEMA IF EXISTS public;',
            'CREATE SCHEMA public;',
            'ALTER SCHEMA public OWNER TO postgres;',
            'COMMENT ON SCHEMA "public" IS \'standard public schema\';',
        ] as $line) {
            $this->assertTrue(PostgresDumpTool::skipsLine($line."\n", 'public'), $line);
        }
    }

    public function test_table_statements_and_other_schemas_are_kept(): void
    {
        foreach ([
            'DROP TABLE IF EXISTS public.users CASCADE;',
            'CREATE TABLE public.users (',
            "SELECT pg_catalog.set_config('search_path', '', false);",
            "COMMENT ON COLUMN public.users.email IS 'schema public';",
            'COPY public.messages (id, message_text) FROM stdin;',
            "1\tCOMMENT ON SCHEMA public IS '' was typed in a chat",
            "COMMENT ON SCHEMA reporting IS '';",
        ] as $line) {
            $this->assertFalse(PostgresDumpTool::skipsLine($line."\n", 'public'), $line);
        }
    }

    public function test_script_copy_keeps_data_rows_and_drops_only_schema_statements(): void
    {
        $in = tempnam(sys_get_temp_dir(), 'rs');
        $out = tempnam(sys_get_temp_dir(), 'rs');
        file_put_contents($in, implode("\n", [
            "COMMENT ON SCHEMA public IS '';",
            'CREATE TABLE public.notes (body text);',
            'COPY public.notes (body) FROM stdin;',
            "COMMENT ON SCHEMA public IS '';",
            '\\.',
            'SELECT 1;',
        ])."\n");

        PostgresDumpTool::copyRestoreScript($in, $out, 'public', "SET lock_timeout = '30s';\n");

        $this->assertSame(implode("\n", [
            "SET lock_timeout = '30s';",
            'CREATE TABLE public.notes (body text);',
            'COPY public.notes (body) FROM stdin;',
            "COMMENT ON SCHEMA public IS '';",   // a data row, kept as it is
            '\\.',
            'SELECT 1;',
        ])."\n", file_get_contents($out));
        @unlink($in);
        @unlink($out);
    }
}

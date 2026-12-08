<?php

namespace App\Services\Backup;

/**
 * Passphrase encryption for backup files, streamed in 1 MiB chunks so a large backup never has
 * to fit in memory.
 *
 * Layout: MAGIC(8) | iterations(4, big-endian) | salt(16) | nonce prefix(8) | chunks...
 * Chunk:  length(4) | AES-256-GCM ciphertext | tag(16)
 * Each chunk's nonce is the prefix plus its number, and the header, the number and a
 * "last chunk" flag are authenticated, so chunks cannot be reordered, swapped between files,
 * cut off or extended without the tag check failing.
 */
class BackupCipher
{
    public const MAGIC = "CMPSBK\x00\x01";

    private const HEADER_BYTES = 36;

    private const CHUNK_BYTES = 1048576;

    private const MIN_ITERATIONS = 1000;

    private const MAX_ITERATIONS = 5000000;

    public function encryptFile(string $source, string $target, string $passphrase, int $iterations): void
    {
        $iterations = max(self::MIN_ITERATIONS, min(self::MAX_ITERATIONS, $iterations));
        $salt = random_bytes(16);
        $prefix = random_bytes(8);
        $header = self::MAGIC.pack('N', $iterations).$salt.$prefix;
        $key = $this->key($passphrase, $salt, $iterations);

        $in = $this->open($source, 'rb');
        $out = $this->open($target, 'wb');
        try {
            fwrite($out, $header);
            $counter = 0;
            $chunk = (string) fread($in, self::CHUNK_BYTES);
            do {
                $next = feof($in) ? '' : (string) fread($in, self::CHUNK_BYTES);
                $last = $next === '' && feof($in);
                $tag = '';
                $cipher = openssl_encrypt($chunk, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $prefix.pack('N', $counter), $tag, $header.pack('N', $counter).($last ? "\x01" : "\x00"), 16);
                if ($cipher === false) {
                    throw new BackupException('dump_failed');
                }
                fwrite($out, pack('N', strlen($cipher)).$cipher.$tag);
                $counter++;
                $chunk = $next;
            } while (! $last);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    public function decryptFile(string $source, string $target, string $passphrase): void
    {
        $in = $this->open($source, 'rb');
        $out = $this->open($target, 'wb');
        try {
            $header = (string) fread($in, self::HEADER_BYTES);
            if (strlen($header) !== self::HEADER_BYTES || ! str_starts_with($header, self::MAGIC)) {
                throw new BackupException('not_a_backup');
            }
            $iterations = unpack('N', substr($header, 8, 4))[1];
            if ($iterations < self::MIN_ITERATIONS || $iterations > self::MAX_ITERATIONS) {
                throw new BackupException('not_a_backup');
            }
            $salt = substr($header, 12, 16);
            $prefix = substr($header, 28, 8);
            $key = $this->key($passphrase, $salt, $iterations);

            $counter = 0;
            $sawLast = false;
            while (true) {
                $lengthBytes = (string) fread($in, 4);
                if ($lengthBytes === '' && feof($in)) {
                    break;
                }
                if ($sawLast || strlen($lengthBytes) !== 4) {
                    throw new BackupException('damaged');
                }
                $length = unpack('N', $lengthBytes)[1];
                if ($length > self::CHUNK_BYTES) {
                    throw new BackupException('damaged');
                }
                $cipher = $length === 0 ? '' : $this->readExactly($in, $length);
                $tag = $this->readExactly($in, 16);
                // The last chunk is the one with nothing after it.
                $peek = fread($in, 1);
                $last = $peek === '' || $peek === false;
                if (! $last) {
                    fseek($in, -1, SEEK_CUR);
                }
                $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $prefix.pack('N', $counter), $tag, $header.pack('N', $counter).($last ? "\x01" : "\x00"));
                if ($plain === false) {
                    throw new BackupException($counter === 0 ? 'wrong_passphrase' : 'damaged');
                }
                fwrite($out, $plain);
                $sawLast = $last;
                $counter++;
            }
            if (! $sawLast) {
                throw new BackupException('damaged');
            }
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    private function key(string $passphrase, string $salt, int $iterations): string
    {
        return hash_pbkdf2('sha256', $passphrase, $salt, $iterations, 32, true);
    }

    /** @return resource */
    private function open(string $path, string $mode)
    {
        $handle = @fopen($path, $mode);
        if ($handle === false) {
            throw new BackupException($mode === 'rb' ? 'damaged' : 'dump_failed');
        }

        return $handle;
    }

    /** @param resource $handle */
    private function readExactly($handle, int $length): string
    {
        $data = '';
        while (strlen($data) < $length && ! feof($handle)) {
            $data .= (string) fread($handle, $length - strlen($data));
        }
        if (strlen($data) !== $length) {
            throw new BackupException('damaged');
        }

        return $data;
    }
}

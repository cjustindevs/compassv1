<?php

namespace App\Services;

use RuntimeException;

/**
 * Encrypts recording pieces with AES-256-GCM before they leave the server. The key is derived from
 * APP_KEY, so the storage provider only ever holds ciphertext. Each piece is bound to its recording
 * and position, so pieces cannot be swapped between recordings or reordered unnoticed.
 *
 * Format: "CVR1" | 12-byte nonce | 16-byte tag | ciphertext.
 */
class VoiceRecordingCipher
{
    private const MAGIC = 'CVR1';

    public function encrypt(string $plain, string $context): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $nonce, $tag, $context, 16);
        if ($cipher === false) {
            throw new RuntimeException('Recording encryption failed.');
        }

        return self::MAGIC.$nonce.$tag.$cipher;
    }

    public function decrypt(string $blob, string $context): string
    {
        if (strlen($blob) < 32 || ! str_starts_with($blob, self::MAGIC)) {
            throw new RuntimeException('This recording piece is damaged.');
        }
        $plain = openssl_decrypt(substr($blob, 32), 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, substr($blob, 4, 12), substr($blob, 16, 16), $context);
        if ($plain === false) {
            throw new RuntimeException('This recording piece could not be decrypted.');
        }

        return $plain;
    }

    private function key(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = base64_decode(substr($key, 7), true) ?: '';
        }
        if ($key === '') {
            throw new RuntimeException('APP_KEY is not set.');
        }

        return hash_hkdf('sha256', $key, 32, 'compass:voice-recordings:v1');
    }
}

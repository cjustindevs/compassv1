<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Authenticator-app codes (TOTP, RFC 6238: HMAC-SHA1, 6 digits, 30-second steps), as used by Google
 * Authenticator, Microsoft Authenticator and Authy. Nothing leaves COMPASS: the phone and the server
 * share a secret and both derive the same code from the current time. Recovery codes are stored hashed.
 */
class TwoFactorService
{
    public const DIGITS = 6;

    public const PERIOD = 30;

    public const RECOVERY_CODES = 8;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Administrators must use two-factor when the deployment requires it. */
    public function requiredFor(User $user): bool
    {
        return $user->role === 'admin' && (bool) config('compass.admin_two_factor_required', true);
    }

    public function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    public function codeAt(string $secret, int $timestamp): string
    {
        $counter = intdiv($timestamp, self::PERIOD);
        $hash = hash_hmac('sha1', pack('N2', $counter >> 32, $counter & 0xFFFFFFFF), $this->base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Accept the current code or one step either side (phone clocks drift). A code that was already
     * used for this account is refused, so an observed code cannot be replayed.
     */
    public function verify(string $secret, string $code, ?int $userId = null): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== self::DIGITS) {
            return false;
        }
        $now = now()->timestamp;
        foreach ([0, -1, 1] as $drift) {
            $at = $now + $drift * self::PERIOD;
            if (hash_equals($this->codeAt($secret, $at), $code)) {
                $step = intdiv($at, self::PERIOD);
                if ($userId !== null) {
                    $key = 'two-factor-step:'.$userId;
                    if ((int) Cache::get($key, 0) >= $step) {
                        return false;
                    }
                    Cache::put($key, $step, now()->addMinutes(5));
                }

                return true;
            }
        }

        return false;
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        $label = rawurlencode('COMPASS:'.$user->email);

        return 'otpauth://totp/'.$label.'?secret='.$secret.'&issuer=COMPASS&algorithm=SHA1&digits='.self::DIGITS.'&period='.self::PERIOD;
    }

    /** QR code as inline SVG (no outside service). */
    public function qrSvg(string $url): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd));
        $svg = $writer->writeString($url);

        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
    }

    /** New plain recovery codes (shown once) and their hashes (stored). */
    public function newRecoveryCodes(): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $plain = [];
        while (count($plain) < self::RECOVERY_CODES) {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $plain[] = substr($code, 0, 4).'-'.substr($code, 4);
        }

        return [$plain, array_map(fn ($c) => password_hash($c, PASSWORD_DEFAULT), $plain)];
    }

    /** Use a recovery code once; it is removed after a match. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strlen($code) !== 8) {
            return false;
        }
        $code = substr($code, 0, 4).'-'.substr($code, 4);
        $hashes = $user->two_factor_recovery_codes ?? [];
        foreach ($hashes as $index => $hash) {
            if (password_verify($code, $hash)) {
                unset($hashes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    public function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text));
        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(strpos(self::BASE32, $char)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}

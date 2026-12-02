<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * COMPASS paper, Duplicate Registration Validation: a Helper account stays unusable until the Helper
 * confirms their email. Staff-created Helpers sign in with the temporary password, then enter a
 * 6-digit code sent to that email (10 minutes, 5 tries). Delivery follows the registration code:
 * Resend API when configured, otherwise the app mailer; local demo mode shows the code on screen.
 */
class HelperEmailConfirmation
{
    public const MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public function needsConfirmation(?User $user): bool
    {
        return $user !== null && $user->role === 'helper' && $user->email_verified_at === null;
    }

    private function key(User $user): string
    {
        return 'helper-email-code:'.$user->id;
    }

    /** @return array{sent: bool, message: string} */
    public function send(User $user): array
    {
        $otp = (string) random_int(100000, 999999);
        $demo = app(OtpMailConfiguration::class)->demoEnabled();
        try {
            if (! $demo && app(OtpMailConfiguration::class)->usesResendApi()) {
                app(ResendOtpMail::class)->send($user->email, $otp);
            } elseif (! $demo) {
                Mail::send('emails.otp', ['otp' => $otp], fn ($message) => $message->to($user->email)->subject('COMPASS - Email Verification Code'));
            }
        } catch (\Throwable $e) {
            Log::warning('Helper email confirmation code could not be sent', ['exception_type' => get_class($e), 'user_id' => $user->id]);

            return ['sent' => false, 'message' => 'We could not send the code right now. Try again in a minute, or ask your Adviser to check your email address.'];
        }
        Cache::put($this->key($user), ['hash' => Hash::make($otp), 'attempts' => 0], now()->addMinutes(self::MINUTES));

        return ['sent' => true, 'message' => $demo
            ? 'DEMO ONLY - Verification code: '.$otp.'. No email was sent. Expires in '.self::MINUTES.' minutes.'
            : 'We sent a 6-digit code to '.$user->email.'. It expires in '.self::MINUTES.' minutes. Check your spam folder too.'];
    }

    /** @return true|string  true when confirmed, otherwise the reason to show */
    public function confirm(User $user, string $code): bool|string
    {
        $state = Cache::get($this->key($user));
        if (! $state) {
            return 'The code expired or was not sent. Send a new code.';
        }
        if ($state['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($this->key($user));

            return 'Too many wrong codes. Send a new code.';
        }
        if (! preg_match('/^\d{6}$/', $code) || ! Hash::check($code, $state['hash'])) {
            $state['attempts']++;
            Cache::put($this->key($user), $state, now()->addMinutes(self::MINUTES));

            return 'That code is not correct. Check the latest email and try again.';
        }
        Cache::forget($this->key($user));
        $user->forceFill(['email_verified_at' => now()])->save();
        SupportAudit::record('helper_email_confirmed', $user);

        return true;
    }
}

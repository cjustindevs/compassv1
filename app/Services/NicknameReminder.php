<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * "Forgot your nickname?": a Seeker gives their private recovery email and, if a Seeker
 * account uses it, the nickname is emailed there. Staff and unknown addresses get nothing,
 * and the page answers the same way either way. Email addresses are never logged.
 */
class NicknameReminder
{
    public const STATUS = 'If a COMPASS account uses this email, we\'ve sent its nickname there. Check your inbox and spam folder.';

    public function __construct(private AccountRecoveryService $recovery) {}

    /** The nickname for an active Seeker whose recovery email this is, or null. */
    public function nicknameFor(string $email): ?string
    {
        $user = User::where('role', 'seeker')->where('is_active', true)
            ->where('recovery_email_hash', $this->recovery->emailHash($email))->with('helpSeeker')->first();
        if (! $user) {
            return null;
        }

        return $user->helpSeeker?->generated_alias ?: Str::before($user->email, '@');
    }

    /** Sends the reminder when the email belongs to a Seeker. Never throws. */
    public function send(string $email): void
    {
        $nickname = $this->nicknameFor($email);
        if ($nickname === null) {
            return;
        }
        $to = $this->recovery->normalize($email);
        try {
            $html = view('emails.nickname-reminder', ['nickname' => $nickname, 'login' => route('login')])->render();
            $subject = 'COMPASS - Your nickname';
            $mail = app(OtpMailConfiguration::class);
            if ($mail->usesResendApi()) {
                app(ResendOtpMail::class)->sendHtml($to, $subject, $html, 'nickname-reminder');
            } else {
                if (! $mail->canDeliver((string) config('mail.default'))) {
                    throw new MailDeliveryFailure('non_delivering_mailer');
                }
                Mail::html($html, fn ($m) => $m->to($to)->subject($subject));
            }
        } catch (\Throwable $e) {
            Log::warning('Nickname reminder not delivered.', ['reason' => $e instanceof MailDeliveryFailure ? $e->reason : 'delivery_failed']);
        }
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Discourages and records screenshots, printing and copying on pages that show
 * mental-health information. Websites cannot block phone cameras or every
 * capture tool, so this records attempts rather than promising to block them.
 */
class SensitiveGuard
{
    public const MODULE = 'screen_capture';

    /** Seconds between two records of the same action on the same page by the same person. */
    public const REPEAT_WINDOW = 30;

    public const ACTIONS = [
        'screenshot_key' => ['SCREENSHOT_KEY_PRESSED', 'Pressed a screenshot key on %s'],
        'print' => ['PRINT_ATTEMPTED', 'Tried to print %s'],
        'copy' => ['COPY_ATTEMPTED', 'Tried to copy text from %s'],
    ];

    /** Actions the Helper's Adviser hears about. Copy attempts are only logged. */
    private const ADVISER_ALERTS = ['screenshot_key', 'print'];

    /**
     * A sealed description of the page being viewed. Only a page the person could
     * open produces one, so the record endpoint needs no access checks of its own.
     */
    public static function context(User $viewer, string $page, ?Model $target = null): string
    {
        return Crypt::encryptString(json_encode([
            'u' => $viewer->getKey(),
            'p' => Str::limit($page, 120, ''),
            't' => $target?->getTable(),
            'i' => $target?->getKey(),
        ]));
    }

    /**
     * @return array{u:int,p:string,t:?string,i:int|string|null}|null
     */
    public static function open(string $context, User $viewer): ?array
    {
        try {
            $data = json_decode(Crypt::decryptString($context), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || (int) ($data['u'] ?? 0) !== (int) $viewer->getKey()) {
            return null;
        }

        return $data;
    }

    /** Returns false when the same attempt was already recorded in the last 30 seconds. */
    public function record(User $viewer, string $action, array $context, ?Request $request = null): bool
    {
        [$code, $sentence] = self::ACTIONS[$action];
        $key = 'sensitive-guard:'.implode(':', [$viewer->getKey(), $action, $context['t'] ?? '-', $context['i'] ?? '-', md5($context['p'])]);
        if (! Cache::add($key, true, self::REPEAT_WINDOW)) {
            return false;
        }

        $request ??= request();
        $page = $context['p'];

        $log = new AuditLog;
        $log->user_account_id = $viewer->getKey();
        $log->action = $code;
        $log->module = self::MODULE;
        $log->description = sprintf($sentence, $page);
        $log->ip_address = $request->ip();
        $log->user_agent = $request->userAgent();
        $log->target_type = $context['t'] ?? null;
        $log->target_id = $context['i'] ?? null;
        $log->outcome = 'recorded';
        $log->metadata = ['page' => $page];
        $log->save();

        if ($viewer->role === 'helper' && in_array($action, self::ADVISER_ALERTS, true)) {
            $this->tellAdviser($viewer, $action, $page);
        }

        return true;
    }

    private function tellAdviser(User $helperUser, string $action, string $page): void
    {
        $helper = $helperUser->helper;
        $adviserUserId = $helper?->adviser?->user_account_id;
        if (! $adviserUserId) {
            return;
        }

        $name = $helperUser->name ?: 'A Helper';
        Notification::create([
            'user_account_id' => $adviserUserId,
            'title' => $action === 'print' ? 'Print attempt on a session page' : 'Screenshot attempt on a session page',
            'message' => $action === 'print'
                ? "{$name} tried to print {$page}. The attempt is in the audit log."
                : "{$name} pressed a screenshot key on {$page}. The attempt is in the audit log.",
            'notification_type' => 'system',
            'link' => '/adviser/helper/'.$helper->id,
        ]);
    }
}

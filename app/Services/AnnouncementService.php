<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Program announcements (COMPASS paper, Notification System). Administrators can write to any
 * role; Advisers can write to their own Helpers and to the Moderators. Each active recipient gets a
 * notification that opens the full announcement.
 */
class AnnouncementService
{
    /** Audience keys Administrators may choose (user roles). */
    public const ADMIN_AUDIENCES = [
        'seeker' => 'Help Seekers',
        'helper' => 'Helpers',
        'moderator' => 'Moderators',
        'adviser' => 'Advisers',
        'professional' => 'Psychology Professionals',
        'admin' => 'Administrators',
    ];

    /** Audience keys Advisers may choose. */
    public const ADVISER_AUDIENCES = [
        'my_helpers' => 'My Helpers',
        'moderators' => 'Moderators',
    ];

    public function audiences(User $author): array
    {
        return $author->role === 'admin' ? self::ADMIN_AUDIENCES : self::ADVISER_AUDIENCES;
    }

    /** Active recipients for the chosen audience, never including the author. */
    public function recipients(User $author, array $audience): Collection
    {
        $active = User::query()->where('is_active', true)->whereKeyNot($author->id);
        if ($author->role === 'admin') {
            return $active->whereIn('role', array_intersect(array_keys(self::ADMIN_AUDIENCES), $audience))->pluck('id');
        }

        $ids = collect();
        if (in_array('my_helpers', $audience, true) && $author->adviser) {
            $ids = $ids->merge((clone $active)->where('role', 'helper')
                ->whereIn('id', Helper::where('adviser_id', $author->adviser->id)->select('user_account_id'))->pluck('id'));
        }
        if (in_array('moderators', $audience, true)) {
            $ids = $ids->merge((clone $active)->where('role', 'moderator')->pluck('id'));
        }

        return $ids->unique()->values();
    }

    public function post(User $author, string $title, string $message, array $audience): Announcement
    {
        return DB::transaction(function () use ($author, $title, $message, $audience) {
            $recipients = $this->recipients($author, $audience);
            $announcement = Announcement::create(['author_user_id' => $author->id, 'author_role' => $author->role,
                'title' => $title, 'message' => $message, 'audience' => array_values($audience), 'recipient_count' => $recipients->count()]);
            foreach ($recipients as $userId) {
                Notification::create(['user_account_id' => $userId, 'notification_type' => 'announcement', 'type_icon' => 'ANN',
                    'title' => 'Announcement: '.$title, 'message' => \Illuminate\Support\Str::limit($message, 180),
                    'link' => '/announcements/'.$announcement->id, 'popup_event_key' => $announcement->eventKey()]);
                Cache::forget('unread_count_'.$userId);
            }
            SupportAudit::record('announcement_posted', $announcement, ['audience' => $audience, 'recipients' => $recipients->count()]);

            return $announcement;
        });
    }

    /** Removes the announcement and the notifications it created. */
    public function withdraw(Announcement $announcement): void
    {
        DB::transaction(function () use ($announcement) {
            $userIds = Notification::withoutGlobalScopes()->where('popup_event_key', $announcement->eventKey())->pluck('user_account_id');
            Notification::withoutGlobalScopes()->where('popup_event_key', $announcement->eventKey())->delete();
            $userIds->each(fn ($id) => Cache::forget('unread_count_'.$id));
            SupportAudit::record('announcement_withdrawn', $announcement, ['title' => $announcement->title]);
            $announcement->delete();
        });
    }

    /** Announcements sent to this user by someone else (newest first), from the notifications they received. */
    public function received(User $user, int $limit = 30)
    {
        $ids = Notification::withoutGlobalScopes()->where('user_account_id', $user->id)->where('popup_event_key', 'like', 'announcement:%')
            ->pluck('popup_event_key')->map(fn ($key) => (int) substr($key, strlen('announcement:')))->filter()->unique();

        return Announcement::with('author')->whereIn('id', $ids)->where('author_user_id', '!=', $user->id)->latest()->latest('id')->limit($limit)->get();
    }

    /** Announcements the user may manage: Administrators see all; Advisers see their own. */
    public function managed(User $user)
    {
        return Announcement::with('author')->when($user->role !== 'admin', fn ($q) => $q->where('author_user_id', $user->id))
            ->latest()->latest('id');
    }
}

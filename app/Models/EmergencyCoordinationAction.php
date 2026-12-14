<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing an Adviser or Moderator did on an emergency, shown to everyone on the coordination page. */
class EmergencyCoordinationAction extends Model
{
    /** Actions a person records after doing them. */
    public const ACTIONS = [
        'called_911' => 'Called emergency services (911)',
        'called_ncmh' => 'Called the NCMH crisis line (1553)',
        'contacted_campus' => 'Contacted campus security or the clinic',
        'checked_helper' => 'Checked in with the Helper',
        'joined_session' => 'Joined the live session to monitor',
        'other' => 'Other action',
    ];

    /** Ready-made guidance sent to the Helper in the session. */
    public const GUIDANCE = [
        'stay' => 'Stay with the Seeker and keep them talking. Support is being coordinated.',
        'hotlines' => 'Share the NCMH crisis line 1553 and emergency number 911 with the Seeker.',
        'safety' => 'Ask the Seeker if they are safe right now and where they are.',
        'note' => null,
    ];

    /** Recorded when guidance is sent, so it shows in the log too. */
    public const GUIDED = 'guided_helper';

    protected $fillable = ['source', 'incident_id', 'user_account_id', 'role', 'action', 'note'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_account_id');
    }

    public function getLabelAttribute(): string
    {
        return $this->action === self::GUIDED ? 'Sent guidance to the Helper' : (self::ACTIONS[$this->action] ?? 'Action');
    }

    public function getActorNameAttribute(): string
    {
        $user = $this->user;
        if (! $user) return 'Former user';
        $profile = $user->role === 'adviser' ? $user->adviser : ($user->role === 'moderator' ? $user->moderator : null);

        return ($profile?->full_name ?: $user->name).' ('.ucfirst($user->role).')';
    }
}

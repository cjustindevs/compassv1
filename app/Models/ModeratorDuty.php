<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** One dated duty day for a Moderator (Philippine Time). An absent Moderator may name a covering colleague. */
class ModeratorDuty extends Model
{
    public const SCHEDULED = 'scheduled';
    public const ABSENT = 'absent';

    protected $fillable = ['moderator_id', 'date', 'shift_start', 'shift_end', 'status', 'cover_moderator_id', 'absence_note', 'created_by'];

    protected $casts = ['date' => 'date'];

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(Moderator::class);
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Moderator::class, 'cover_moderator_id');
    }

    /** [start, end] in Philippine Time. An end before the start runs past midnight. */
    public function window(): array
    {
        $day = Carbon::parse($this->date->toDateString(), 'Asia/Manila');
        $start = $day->copy()->setTimeFromTimeString(substr((string) $this->shift_start, 0, 5));
        $end = $day->copy()->setTimeFromTimeString(substr((string) $this->shift_end, 0, 5));
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function coversNow(?Carbon $at = null): bool
    {
        [$start, $end] = $this->window();
        $at = ($at ?? now())->copy()->timezone('Asia/Manila');

        return $at->gte($start) && $at->lt($end);
    }

    public function label(): string
    {
        return Moderator::shiftLabel(substr((string) $this->shift_start, 0, 5), substr((string) $this->shift_end, 0, 5));
    }
}

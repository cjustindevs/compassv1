<?php

namespace App\Services;

use App\Models\Referral;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfessionalAnalytics
{
    public const RECEIVED_DATE = 'COALESCE(professional_notified_at, created_at)';
    // completed_at is set when the referral completes (by the Professional since Dec 15, by the Adviser's confirmation before).
    public const COMPLETED_DATE = "COALESCE(referrals.completed_at, (SELECT MAX(reviewed_at) FROM referral_completion_reviews WHERE referral_completion_reviews.referral_id = referrals.id AND review_status = 'confirmed' AND reviewed_by IS NOT NULL))";
    public const STATUSES = [Referral::STATUS_PENDING_PROFESSIONAL, Referral::STATUS_ACCEPTED, Referral::STATUS_IN_PROGRESS, Referral::STATUS_COMPLETED, Referral::STATUS_CLOSED];

    public function base(int $professionalId): Builder
    {
        return Referral::professionalAuthorized()->where('professional_id', $professionalId)
            ->whereHas('session', fn ($q) => $q->where('is_test_record', false)->whereNull('duplicate_of_id'));
    }

    public function filters(Request $request): array
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'activity' => 'nullable|in:received,completed,closed',
        ]);
        $data['activity'] = $data['activity'] ?? 'received';
        return $data;
    }

    public function records(int $professionalId, AnalyticsPeriod $period, array $filters): Builder
    {
        $query = $this->base($professionalId)->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $date = match ($filters['activity']) {
            'completed' => self::COMPLETED_DATE,
            'closed' => 'closed_date',
            default => self::RECEIVED_DATE,
        };
        if ($filters['activity'] === 'completed') $query->whereIn('status', Referral::COMPLETED_STATUSES);
        if ($filters['activity'] === 'closed') $query->where('status', Referral::STATUS_CLOSED);

        return $period->constrain($query, $date)->select('referrals.*')->selectRaw(self::COMPLETED_DATE.' AS confirmed_completion_at')->withCasts(['confirmed_completion_at'=>'datetime'])->orderByDesc(DB::raw($date))->orderByDesc('id');
    }

    public function data(int $professionalId, AnalyticsPeriod $period, ?string $status = null): array
    {
        $base = $this->base($professionalId)->when($status, fn ($q, $value) => $q->where('status', $value));
        $received = $period->constrain(clone $base, self::RECEIVED_DATE);
        $statuses = (clone $received)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $current = (clone $base)->whereHas('session', fn ($q) => $q->whereNull('archived_at'));
        $reply = $period->constrain(clone $base, 'accepted_at')->whereIn('status', [...Referral::ACTIVE_STATUSES, ...Referral::COMPLETED_STATUSES])->whereNotNull('professional_notified_at')
            ->whereColumn('accepted_at', '>=', 'professional_notified_at');
        $samples = (clone $reply)->count();
        $hours = $samples ? round((float) $reply->selectRaw('AVG('.\App\Support\DatabaseHelper::secondsBetween('accepted_at', 'professional_notified_at').') / 3600 AS hours')->value('hours'), 4) : null;
        $completed = $period->series((clone $base)->whereIn('status', Referral::COMPLETED_STATUSES), self::COMPLETED_DATE);
        $accepted = (clone $received)->whereNotNull('accepted_at')->whereColumn('accepted_at', '>=', DB::raw(self::RECEIVED_DATE))->where('accepted_at', '<=', now('UTC'))->count();
        $total = (clone $received)->count();
        $awaitingReview = (clone $current)->whereIn('status', Referral::ACTIVE_STATUSES)->get()
            ->filter(fn ($referral) => $referral->hasPendingCompletion())->count();

        return $period->dates() + [
            'received' => $period->series(clone $base, self::RECEIVED_DATE), 'completed' => $completed,
            'closed' => $period->constrain((clone $base)->where('status', Referral::STATUS_CLOSED), 'closed_date')->count(),
            'pending_now' => (clone $current)->where('status', Referral::STATUS_PENDING_PROFESSIONAL)->count(),
            'active_now' => (clone $current)->whereIn('status', Referral::ACTIVE_STATUSES)->count(),
            'response_hours' => $hours, 'response_minutes' => $hours === null ? null : round($hours * 60, 2), 'response_samples' => $samples,
            'awaiting_review_now' => $awaitingReview,
            'confirmed_completions' => $completed['total'],
            'legacy_completions_without_confirmation' => (clone $base)->whereIn('status', Referral::COMPLETED_STATUSES)->whereDoesntHave('completionReviews', fn ($q) => $q->where('review_status','confirmed')->whereNotNull('reviewed_by'))->count(),
            'outcomes' => $period->constrain((clone $base)->where('status', Referral::STATUS_COMPLETED), self::COMPLETED_DATE)
                ->selectRaw('outcome, COUNT(*) AS total')->groupBy('outcome')->pluck('total', 'outcome')->all(),
            'accepted' => $accepted, 'acceptance_rate' => $total ? round(100 * $accepted / $total, 1) : null,
            'statuses' => ['labels' => array_map(fn ($state) => ucwords(str_replace('_', ' ', $state)), self::STATUSES), 'values' => array_map(fn ($state) => (int) ($statuses[$state] ?? 0), self::STATUSES)],
            'legacy_received' => (clone $received)->whereNull('professional_notified_at')->count(),
            'missing_completion_dates' => (clone $base)->where('status', Referral::STATUS_COMPLETED)->whereNull(DB::raw(self::COMPLETED_DATE))->count(),
        ];
    }
}

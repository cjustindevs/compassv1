<?php

namespace App\Services;

use App\Events\QueueUpdated;
use App\Models\Helper;
use App\Models\QueueRequest;
use App\Models\User;
use App\Traits\BroadcastsSafely;
use Illuminate\Support\Facades\DB;

class QueueManagementService
{
    use BroadcastsSafely;

    protected int $maxQueueWaitMinutes = 30;

    protected array $priorityWeights = [
        'emergency' => 1,
        'high' => 2,
        'moderate' => 3,
        'low' => 4,
    ];

    public function prepareQueue(QueueRequest $queue): void
    {
        $queue->queue_position = $this->calculateQueuePosition($queue);
        $queue->estimated_wait = $this->calculateEstimatedWait($queue->priority_level);
        $queue->save();
    }

    public function addToQueue(QueueRequest $queue): void
    {
        $queue->queue_position = $this->calculateQueuePosition($queue);
        $queue->estimated_wait = $this->calculateEstimatedWait($queue->priority_level);
        $queue->save();

        app(HelperMatchingService::class)->processQueueRequest($queue);
        $this->broadcastQueueUpdated();
    }

    public function position(QueueRequest $queue): ?int
    {
        $ids = QueueRequest::where('request_status', 'waiting')
            ->orderByRaw("CASE priority_level WHEN 'emergency' THEN 0 WHEN 'high' THEN 1 WHEN 'moderate' THEN 2 ELSE 3 END")
            ->orderBy('request_date')->orderBy('id')->pluck('id');
        $index = $ids->search(fn ($id) => (int) $id === (int) $queue->id);
        return $index === false ? null : $index + 1;
    }

    protected function calculateQueuePosition(QueueRequest $queue): ?int
    {
        return $this->position($queue);
    }

    protected function sameOrHigherPriorities(string $priority): array
    {
        $weight = $this->priorityWeights[$priority] ?? 4;

        return array_keys(array_filter($this->priorityWeights, fn (int $value) => $value <= $weight));
    }

    protected function calculateEstimatedWait(string $riskLevel): int
    {
        $baseWait = [
            'emergency' => 1,
            'high' => 3,
            'moderate' => 10,
            'low' => 20,
        ][$riskLevel] ?? 15;

        $availableHelpers = Helper::where('status', 'available')
            ->where('availability', 'available')
            ->where('is_ready', true)
            ->where('current_shift_sessions', '<', \App\Support\ProgramRules::sessionsPerDuty())
            ->count();

        if ($availableHelpers > 3) {
            return max(2, $baseWait - 5);
        }

        if ($availableHelpers === 0) {
            return $baseWait + 15;
        }

        return $baseWait;
    }

    public function getQueueData(): array
    {
        return QueueRequest::where('request_status', 'waiting')
            ->with('seeker')
            ->orderByRaw("CASE priority_level WHEN 'emergency' THEN 1 WHEN 'high' THEN 2 WHEN 'moderate' THEN 3 ELSE 4 END")
            ->orderBy('request_date')
            ->get()
            ->map(fn (QueueRequest $item, int $index) => [
                'id' => $item->id,
                'seeker_alias' => $item->seeker->generated_alias ?? 'Anonymous',
                'risk_level' => $item->priority_level,
                'priority' => $this->priorityWeights[$item->priority_level] ?? 4,
                'position' => $index + 1,
                'waiting_time' => $item->request_date?->diffInMinutes(now()) ?? 0,
                'status' => $item->request_status,
                'estimated_wait' => $item->estimated_wait,
            ])
            ->toArray();
    }

    public function checkQueueAging(): void
    {
        QueueRequest::where('request_status', 'waiting')
            ->where('request_date', '<', now()->subMinutes($this->maxQueueWaitMinutes))
            ->get()
            ->each(function (QueueRequest $queue) {
                $minutesWaiting = $queue->request_date->diffInMinutes(now());
                $queue->update(['wait_urgency'=>(int) floor($minutesWaiting / 5), 'max_wait_reached'=>true]);
                // Wait urgency is operational metadata; clinical risk and FIFO remain unchanged.
            });

        $this->broadcastQueueUpdated();
    }

    public function getQueueStats(): array
    {
        $pending = QueueRequest::where('request_status', 'waiting');

        return [
            'total_pending' => (clone $pending)->count(),
            'by_priority' => (clone $pending)->select('priority_level', DB::raw('count(*) as count'))
                ->groupBy('priority_level')
                ->get(),
            'oldest_waiting' => (clone $pending)->orderBy('request_date')->first()?->request_date,
            'avg_wait_time' => (clone $pending)->avg('estimated_wait') ?? 0,
        ];
    }

    public function removeFromQueue(QueueRequest $queue): void
    {
        $queue->update(['request_status' => 'cancelled']);
        $this->broadcastQueueUpdated();
    }

    protected function broadcastQueueUpdated(): void
    {
        foreach (User::where('role', 'moderator')->pluck('id') as $moderatorUserId) {
            $this->broadcastSafely(new QueueUpdated($moderatorUserId));
        }
    }
}

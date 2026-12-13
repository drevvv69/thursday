<?php

namespace App\Services;

use App\Models\Concern;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;

/** Computes review queue attention counts, reminder notifications, and unmatched category gaps. */
class ReviewAttention
{
    /** Build attention KPI counts, oldest pending reminders, and optional category gaps. */
    public function summary(?User $user, ?Collection $concerns = null): array
    {
        $queue = $this->pendingQueue();

        $attention = [
            'due' => $queue->filter(fn ($c) => $c->submitted_at->diffInDays(now()) >= 5 && $c->submitted_at->diffInDays(now()) < 7)->count(),
            'overdue' => $queue->filter(fn ($c) => $c->submitted_at->diffInDays(now()) >= 7 && $c->submitted_at->diffInDays(now()) < 30)->count(),
            'critical' => $queue->filter(fn ($c) => $c->submitted_at->diffInDays(now()) >= 30)->count(),
        ];

        $reminders = $this->oldestReminders($queue);

        if ($user) {
            $this->createReminderNotifications($user, $reminders);
        }

        return [
            'attention' => $attention,
            'reminders' => $reminders,
            'gaps' => $concerns ? $this->ordinanceGaps($concerns) : collect(),
        ];
    }

    /** Ensure pending review reminder notifications exist for the signed-in staff member. */
    public function syncReminders(User $user): void
    {
        $this->createReminderNotifications($user, $this->oldestReminders($this->pendingQueue()));
    }

    private function pendingQueue(): Collection
    {
        return Concern::whereNull('canonical_concern_id')
            ->whereNull('reviewed_at')
            ->where(function ($query) {
                $query->whereNull('reminder_snoozed_at')->orWhere('reminder_snoozed_at', '<=', now());
            })
            ->get(['id', 'reference', 'submitted_at']);
    }

    private function oldestReminders(Collection $queue): Collection
    {
        return $queue->filter(fn ($c) => $c->submitted_at->diffInDays(now()) >= 5)
            ->sortBy('submitted_at')
            ->take(8)
            ->values();
    }

    /** Count unmatched concerns per configured category. */
    private function ordinanceGaps(Collection $concerns): Collection
    {
        return collect(config('concerns.categories'))
            ->map(function ($data, $category) use ($concerns) {
                $count = $concerns->filter(fn ($c) => \in_array($category, $c->categoryKeys(), true) && ! $c->isMatched())->count();

                return ['key' => $category, 'label' => $data['label'], 'count' => $count];
            })
            ->sortByDesc('count')
            ->values();
    }

    private function createReminderNotifications(User $user, Collection $reminders): void
    {
        foreach ($reminders as $concern) {
            $interval = $concern->submitted_at->diff(now());
            $age = (int) $interval->format('%a');
            $level = $age >= 30 ? 'critical' : ($age >= 7 ? 'overdue' : 'due soon');

            if ($level === 'overdue') {
                $days = (int) $interval->format('%a');
                $hours = (int) $interval->format('%h');
                $duration = ($days > 0 ? $days.' '.($days === 1 ? 'day' : 'days').' ' : '')
                    .$hours.' '.($hours === 1 ? 'hr' : 'hrs');
                $recentlyNotified = Notification::query()
                    ->where('user_id', $user->id)
                    ->where('concern_id', $concern->id)
                    ->where('type', 'overdue')
                    ->where('created_at', '>=', now()->subHour())
                    ->exists();

                if (! $recentlyNotified) {
                    Notification::create([
                        'user_id' => $user->id,
                        'concern_id' => $concern->id,
                        'title' => 'Concern review reminder',
                        'message' => $concern->reference.' is overdue by '.$duration.'.',
                        'type' => 'overdue',
                        'link' => route('staff.concerns.show', $concern),
                    ]);
                }

                continue;
            }

            Notification::firstOrCreate([
                'user_id' => $user->id,
                'concern_id' => $concern->id,
                'title' => 'Concern review reminder',
                'message' => $concern->reference.' is '.$level.' ('.$age.' days waiting).',
                'type' => 'reminder',
            ], ['link' => route('staff.concerns.show', $concern)]);
        }
    }
}

<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminActionableNotifications
{
    private const MAIL_FAILURE_TITLE = 'Critical system issue: email/OTP delivery failed';

    public function forAdmin(User $admin): Collection
    {
        if (! $admin->isAdmin()) {
            return collect();
        }

        $items = collect();
        $databaseUnavailable = false;

        try {
            User::query()
                ->where('role', 'sb_member')
                ->where('status', 'pending')
                ->where('is_active', false)
                ->orderBy('created_at')
                ->get(['id', 'name', 'created_at'])
                ->each(function (User $member) use ($items) {
                    $items->push([
                        'id' => null,
                        'title' => 'SB member awaiting password setup',
                        'message' => $member->name.' must sign in with the temporary password and set a permanent password.',
                        'created_at' => $member->created_at,
                        'read_at' => null,
                        'link' => route('admin.members.index', ['role' => 'sb_member', 'status' => 'pending']),
                        'action_label' => 'Review account',
                    ]);
                });
        } catch (QueryException $exception) {
            report($exception);
            $databaseUnavailable = true;
            $items->push($this->systemIssue(
                'Critical system issue: database unavailable',
                'The application could not read account data. Check database connectivity.',
            ));
        }

        if (! $databaseUnavailable) {
            try {
                DB::select('SELECT 1');
            } catch (QueryException $exception) {
                report($exception);
                $items->push($this->systemIssue(
                    'Critical system issue: database unavailable',
                    'The database health check failed. Review System Health.',
                ));
            }
        }

        $storagePath = Storage::disk('local')->path('');
        $totalStorage = @disk_total_space($storagePath);
        $freeStorage = @disk_free_space($storagePath);
        if ($totalStorage !== false && $freeStorage !== false && $totalStorage > 0) {
            $usedPercent = (($totalStorage - $freeStorage) / $totalStorage) * 100;
            if ($usedPercent >= 90) {
                $items->push($this->systemIssue(
                    'Critical system issue: storage running low',
                    'Application storage is '.number_format($usedPercent, 1).'% full. Review System Health.',
                ));
            }
        } else {
            $items->push($this->systemIssue(
                'Critical system issue: storage health unavailable',
                'The application could not read storage capacity. Review System Health.',
            ));
        }

        try {
            $admin->notifications()
                ->where('type', 'critical_system')
                ->where('title', self::MAIL_FAILURE_TITLE)
                ->latest()
                ->limit(3)
                ->get()
                ->each(fn (Notification $notification) => $items->push([
                    'id' => $notification->id,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'created_at' => $notification->created_at,
                    'read_at' => $notification->read_at,
                    'link' => $notification->link ?: route('admin.dashboard'),
                    'action_label' => 'Open System Health',
                ]));
        } catch (QueryException $exception) {
            report($exception);
        }

        return $items
            ->unique(fn (array $item) => $item['title'].'|'.$item['message'])
            ->sortByDesc(fn (array $item) => $item['created_at'] instanceof Carbon
                ? $item['created_at']->getTimestamp()
                : 0)
            ->take(7)
            ->map(fn (array $item) => $this->persistActionable($admin, $item))
            ->values();
    }

    public function recordEmailDeliveryFailure(): void
    {
        try {
            User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('status', 'active')
                ->get(['id'])
                ->each(function (User $admin) {
                    $notification = Notification::query()
                        ->where('user_id', $admin->id)
                        ->where('type', 'critical_system')
                        ->where('title', self::MAIL_FAILURE_TITLE)
                        ->first();

                    $attributes = [
                        'message' => 'Email or OTP delivery failed. Review mail configuration and System Health.',
                        'link' => route('admin.dashboard'),
                        'read_at' => null,
                    ];

                    if ($notification) {
                        $notification->forceFill($attributes)->save();
                    } else {
                        Notification::create([
                            'user_id' => $admin->id,
                            'type' => 'critical_system',
                            'title' => self::MAIL_FAILURE_TITLE,
                            ...$attributes,
                        ]);
                    }
                });
        } catch (QueryException $exception) {
            report($exception);
        }
    }

    public function clearEmailDeliveryFailure(): void
    {
        try {
            $adminIds = User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->where('status', 'active')
                ->pluck('id');

            Notification::query()
                ->whereIn('user_id', $adminIds)
                ->where('type', 'critical_system')
                ->where('title', self::MAIL_FAILURE_TITLE)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        } catch (QueryException $exception) {
            report($exception);
        }
    }

    private function systemIssue(string $title, string $message): array
    {
        return [
            'title' => $title,
            'message' => $message,
            'created_at' => now(),
            'read_at' => null,
            'link' => route('admin.dashboard'),
            'action_label' => 'Open System Health',
        ];
    }

    private function persistActionable(User $admin, array $item): array
    {
        if (! empty($item['id'])) {
            return $item;
        }

        try {
            $notification = Notification::query()->firstOrCreate(
                [
                    'user_id' => $admin->id,
                    'type' => 'admin_actionable',
                    'title' => $item['title'],
                    'message' => $item['message'],
                ],
                ['link' => $item['link']],
            );
            if ($notification->link !== $item['link']) {
                $notification->forceFill(['link' => $item['link']])->save();
            }

            return array_replace($item, [
                'id' => $notification->id,
                'created_at' => $notification->created_at,
                'read_at' => $notification->read_at,
            ]);
        } catch (QueryException $exception) {
            report($exception);

            return $item;
        }
    }
}

<?php

namespace App\Services;

use App\Models\User;
use App\Models\Violation;

class ViolationStrikeManager
{
    public function activeCount(User $user): int
    {
        return Violation::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', 'dismissed')
            ->count();
    }

    public function reconcile(User $user, ?int $previousActiveCount = null): int
    {
        $previousActiveCount ??= (int) $user->violation_count;
        $wasSuspended = $user->status === User::STATUS_SUSPENDED;
        $strikeTier = min(3, $this->activeCount($user));
        $changes = ['violation_count' => $strikeTier];

        if ($strikeTier === 3) {
            $changes += [
                'status' => User::STATUS_SUSPENDED,
                'is_active' => false,
                'submission_suspended_until' => null,
            ];
        } elseif ($strikeTier === 2) {
            if ($wasSuspended || min(3, $previousActiveCount) < 2) {
                $changes['submission_suspended_until'] = now()->addDays(7);
            }

            if ($wasSuspended) {
                $changes['status'] = User::STATUS_ACTIVE;
                $changes['is_active'] = true;
            }
        } else {
            $changes['submission_suspended_until'] = null;

            if ($wasSuspended) {
                $changes['status'] = User::STATUS_ACTIVE;
                $changes['is_active'] = true;
            }
        }

        $user->forceFill($changes)->save();

        return $strikeTier;
    }
}

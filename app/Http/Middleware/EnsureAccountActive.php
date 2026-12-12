<?php

namespace App\Http\Middleware;

use App\Models\Notification;
use App\Models\User;
use App\Services\ViolationStrikeManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Enforces active status and Victoria masterlist eligibility on protected pages. */
class EnsureAccountActive
{
    public function __construct(private ViolationStrikeManager $strikeManager)
    {
    }

    /** Let the request through only if the account is still active. */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user) {
            $this->markReferencedNotificationsRead($request, $user);
        }

        $isCitizen = $user && $user->role === 'citizen';
        $notOnMasterlist = $isCitizen && ! $user->is_victoria_masterlist && $user->verified_at === null;

        if ($isCitizen && ! $notOnMasterlist) {
            $activeStrikeCount = $this->strikeManager->activeCount($user);
            if (
                $activeStrikeCount !== (int) $user->violation_count
                || ($activeStrikeCount >= 3 && $user->status !== User::STATUS_SUSPENDED)
                || ($activeStrikeCount < 3 && $user->status === User::STATUS_SUSPENDED)
            ) {
                $this->strikeManager->reconcile($user);
            }

            if ($user->status === User::STATUS_SUSPENDED || $activeStrikeCount >= 3) {
                return $request->routeIs('citizen.suspended')
                    ? $next($request)
                    : redirect()->route('citizen.suspended');
            }

            if ($request->routeIs('citizen.suspended')) {
                return redirect()->route('citizen.dashboard');
            }
        }

        if ($user && ($user->status !== 'active' || ! $user->is_active || $notOnMasterlist)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($notOnMasterlist) {
                return redirect()->route('login')->withErrors([
                    'email' => 'This account is not on the Victoria citizen masterlist. Please contact the Municipal Hall.',
                ]);
            }

            return redirect()->route('login')->withErrors(['email' => 'This account is not active. Please contact the Municipal Hall.']);
        }

        return $next($request);
    }

    private function markReferencedNotificationsRead(Request $request, User $user): void
    {
        $requestQuery = $request->query();
        $requestPath = $request->getPathInfo();
        $requestHost = strtolower($request->getHost());

        $user->notifications()
            ->whereNull('read_at')
            ->get(['id', 'link'])
            ->each(function (Notification $notification) use ($requestPath, $requestQuery, $requestHost) {
                if (! $notification->link) {
                    return;
                }

                $target = parse_url($notification->link);
                if ($target === false) {
                    return;
                }
                if (isset($target['host']) && strtolower($target['host']) !== $requestHost) {
                    return;
                }
                if (($target['path'] ?? '/') !== $requestPath) {
                    return;
                }

                $targetQuery = [];
                parse_str($target['query'] ?? '', $targetQuery);
                foreach ($targetQuery as $key => $value) {
                    if (($requestQuery[$key] ?? null) !== $value) {
                        return;
                    }
                }

                $notification->forceFill(['read_at' => now()])->save();
            });
    }
}

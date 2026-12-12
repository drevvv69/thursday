<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureRoleSessionTimeout
{
    private const TIMEOUT_SECONDS = 20 * 60;

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff', 'sb_member'], true)) {
            return $next($request);
        }

        $lastActivity = (int) $request->session()->get('role_last_activity_at', 0);
        if ($lastActivity > 0 && now()->timestamp - $lastActivity >= self::TIMEOUT_SECONDS) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Your session expired after 20 minutes of inactivity. Please sign in again.');
        }

        $request->session()->put('role_last_activity_at', now()->timestamp);

        return $next($request);
    }
}

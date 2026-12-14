<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $isOfficialAccount = $user && in_array($user->role, ['staff', 'sb_member', 'admin'], true);

        if ($isOfficialAccount && in_array($user->status, [User::STATUS_INACTIVE, User::STATUS_SUSPENDED], true)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => $user->status === User::STATUS_SUSPENDED
                    ? 'This account is suspended. Please contact the Municipal Hall.'
                    : 'This account is not active. Please contact the Municipal Hall.',
            ]);
        }

        if ($user && $user->must_change_password) {
            $allowedRoutes = $isOfficialAccount
                ? ['password.force.form', 'password.force.update', 'logout']
                : ['password.force', 'password.force.update', 'password.force.legacy.update', 'logout'];

            if (! $request->routeIs(...$allowedRoutes)) {
                return redirect()->route($isOfficialAccount ? 'password.force.form' : 'password.force');
            }
        }

        return $next($request);
    }
}

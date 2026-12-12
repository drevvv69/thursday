<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Protects staff and SB-member pages from other account roles. */
class EnsureSbMember
{
    /** Let staff users through; send everyone else to their own area. */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, ['staff', 'sb_member'], true)) {
            return $user ? redirect()->route($user->homeRoute()) : redirect()->route('login');
        }

        return $next($request);
    }
}

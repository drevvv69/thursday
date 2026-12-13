<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockAdminTriage
{
    public function handle(Request $request, Closure $next): Response
    {
        AuditLogger::security(
            'Blocked Admin triage access',
            $request->method().' '.$request->path(),
            $request->user(),
        );

        return redirect()
            ->route('admin.dashboard')
            ->with('status', 'Triage queue operations are restricted to Municipal Staff / SB officers.');
    }
}

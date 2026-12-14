<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveRelease
{
    public function handle(Request $request, Closure $next): Response
    {
        $slot = getenv('SCP_SCHEDULER_SLOT');
        if (! $slot || ($request->isMethodSafe() && $request->is('up', 'login'))) {
            return $next($request);
        }

        $state = getenv('SCP_SCHEDULER_STATE') ?: storage_path('app/.scp-scheduler');
        $active = @file_get_contents($state.'/active');
        if ($active !== false && rtrim($active, "\r\n") === $slot) {
            return $next($request);
        }

        $headers = ['Retry-After' => '5', 'Cache-Control' => 'no-store'];
        $message = 'Workspace sedang diperbarui. Coba lagi sebentar.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 503, $headers)
            : response($message, 503, $headers);
    }
}

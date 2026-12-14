<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

class StartPlannerSession extends StartSession
{
    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        // Background reads must not age form flash data or replace the navigation URL.
        if ($request->isMethodSafe() && ($request->routeIs('team.notices', 'media.*', 'drive.files.preview', 'drive.planner-options')
            || ($request->ajax() && $request->routeIs('contents.detail')))) {
            $request->setLaravelSession($this->startSession($request, $session));

            return $next($request);
        }

        return parent::handleStatefulRequest($request, $session, $next);
    }
}

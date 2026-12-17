<?php

namespace App\Http\Middleware;

use App\Services\Rbac\AccessControl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Gate for every dashboard page (alias `dashboard`). Page and action access
 * is then checked per route with `can:<permission>`.
 *
 * - The user must be ACTIVE and their role must grant at least one
 *   permission; otherwise they are logged out (a JSON request gets 403).
 *   CSAs hold no dashboard permissions, so they cannot use the dashboard.
 * - Their access snapshot (permissions + menu) must load. It normally comes
 *   from the session, filled by the loading screen after login; when stale
 *   it is reloaded here. If the RBAC tables cannot be read the request gets
 *   the "Failed to load dashboard" screen (503) instead of a broken page.
 */
class EnsureDashboardAccess
{
    public function __construct(private readonly AccessControl $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->status !== 'ACTIVE') {
            return $this->deny($request, 'Unauthorized access.');
        }

        try {
            $snapshot = $this->access->forUser($user);
        } catch (Throwable $e) {
            report($e);

            return $request->expectsJson()
                ? response()->json(['message' => 'Failed to load dashboard.'], 503)
                : response()->view('access.loading', ['failed' => true], 503);
        }

        if ($snapshot['permissions'] === []) {
            return $this->deny($request, 'Your account has no access to the dashboard.');
        }

        return $next($request);
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['login' => $message]);
    }
}

// TODO: None

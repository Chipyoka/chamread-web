<?php

namespace App\Http\Controllers;

use App\Services\Rbac\AccessControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\View;
use Throwable;

/**
 * The loading screen shown once after login: it loads the user's role,
 * permissions and menu into the session (AccessControl::load), then sends
 * them to the page they asked for or their first menu page.
 */
class AccessLoadingController extends Controller
{
    public function __construct(private readonly AccessControl $access) {}

    /**
     * The spinner page; its script calls load().
     */
    public function show(Request $request): View
    {
        return view('access.loading', [
            'failed' => false,
            'next' => $this->safeNext($request->query('next')),
        ]);
    }

    /**
     * Load the access snapshot. Answers where to go next, the login page when
     * the role has no dashboard access, or 503 when loading failed.
     */
    public function load(Request $request): JsonResponse
    {
        $user = $request->user();

        try {
            $snapshot = $this->access->load($user);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Failed to load dashboard.'], 503);
        }

        if ($user->status !== 'ACTIVE' || $snapshot['permissions'] === []) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            // Shown by the login form, as a redirect()->withErrors() would.
            session()->flash('errors', (new ViewErrorBag)->put('default', new MessageBag([
                'login' => $user->status !== 'ACTIVE' ? 'Unauthorized access.' : 'Your account has no access to the dashboard.',
            ])));

            return response()->json(['redirect' => route('login')]);
        }

        return response()->json([
            'redirect' => $this->safeNext($request->input('next')) ?? $this->access->homeUrl($user),
        ]);
    }

    /**
     * The user's first menu page, through the loading screen when their
     * access is not loaded yet. Used by "/" and the logo.
     */
    public function home(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $this->access->isLoaded($user)) {
            return redirect()->route('access.loading');
        }

        return redirect($this->access->homeUrl($user) ?? route('access.loading'));
    }

    /**
     * $next when it is a path on this site, else null (no open redirects).
     */
    private function safeNext(mixed $next): ?string
    {
        if (! is_string($next) || $next === '') {
            return null;
        }

        $base = url('/');

        if (str_starts_with($next, $base.'/') || $next === $base) {
            return $next;
        }

        return str_starts_with($next, '/') && ! str_starts_with($next, '//') ? url($next) : null;
    }
}

// TODO: None

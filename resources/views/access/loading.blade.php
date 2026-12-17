{{--
    Loading screen shown once after login while the user's role, permissions
    and menu load (AccessLoadingController). With $failed it is the
    "Failed to load dashboard" screen, also rendered by EnsureDashboardAccess
    when the RBAC tables cannot be read.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Chamread') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-700">
    <main class="min-h-dvh flex items-center justify-center p-6">
        <div id="loading" class="flex flex-col items-center gap-3 {{ $failed ? 'hidden' : '' }}" role="status" aria-live="polite">
            <svg class="h-8 w-8 animate-spin text-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"></circle>
                <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
            </svg>
            <p class="text-sm text-gray-500">Loading...</p>
        </div>

        <div id="failed" class="flex flex-col items-center gap-3 text-center {{ $failed ? '' : 'hidden' }}" role="alert">
            <svg class="h-8 w-8 text-red-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <p class="text-base font-semibold text-gray-700">Failed to load dashboard</p>
            <p class="text-sm text-gray-500">Check your connection and try again. If it keeps failing, contact IT.</p>
            <div class="flex items-center gap-2 mt-2">
                <a href="{{ route('access.loading', ['next' => $next ?? request()->fullUrl()]) }}" class="btn btn-primary">Retry</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary">Log out</button>
                </form>
            </div>
        </div>
    </main>

    @unless($failed)
        <script>
            (async () => {
                const show = (id) => {
                    document.getElementById('loading').classList.toggle('hidden', id !== 'loading');
                    document.getElementById('failed').classList.toggle('hidden', id !== 'failed');
                };

                try {
                    const response = await fetch(@js(route('access.load')), {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ next: @js($next) }),
                    });
                    const data = await response.json();

                    if (!response.ok || !data.redirect) {
                        throw new Error(data.message || response.statusText);
                    }

                    window.location.replace(data.redirect);
                } catch (error) {
                    show('failed');
                }
            })();
        </script>
    @endunless
</body>
</html>

{{-- TODO: None --}}

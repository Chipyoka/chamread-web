{{--
    403: the user's role does not grant the permission for this page.
    Actions (POST, PUT, ...) go back with a message instead (bootstrap/app.php).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>No access · {{ config('app.name', 'Chamread') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-700">
    <main class="min-h-dvh flex items-center justify-center p-6">
        <div class="flex flex-col items-center gap-3 text-center">
            <svg class="h-8 w-8 text-amber-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <p class="text-base font-semibold text-gray-700">You don't have access to this page</p>
            <p class="text-sm text-gray-500">Your role does not include it. Ask an administrator if you need it.</p>
            <a href="{{ route('home') }}" class="btn btn-primary mt-2">Go to my dashboard</a>
        </div>
    </main>
</body>
</html>

{{-- TODO: None --}}

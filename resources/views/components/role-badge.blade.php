{{--
    Role badge: the role's name in its colour (Roles & Permissions screen).

    Props:
      code  The role code (users.role).

    Usage:
      <x-role-badge :code="$user->role" />
--}}
@props(['code'])

@php
    // Full class strings so Tailwind keeps them; keys are config('rbac.colors').
    $palette = [
        'gray' => 'bg-gray-100 text-gray-800',
        'red' => 'bg-red-100 text-red-800',
        'orange' => 'bg-orange-100 text-orange-800',
        'yellow' => 'bg-yellow-100 text-yellow-800',
        'green' => 'bg-green-100 text-green-800',
        'teal' => 'bg-teal-100 text-teal-800',
        'blue' => 'bg-blue-100 text-blue-800',
        'indigo' => 'bg-indigo-100 text-indigo-800',
        'purple' => 'bg-purple-100 text-purple-800',
        'pink' => 'bg-pink-100 text-pink-800',
    ];
    $role = app(\App\Services\Rbac\AccessControl::class)->roles()->get($code);
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center px-2.5 py-1 rounded-sm text-xxs uppercase font-medium ' . ($palette[$role['color'] ?? 'gray'] ?? $palette['gray'])]) }}>
    {{ $role['name'] ?? $code }}
</span>

{{-- TODO: None --}}

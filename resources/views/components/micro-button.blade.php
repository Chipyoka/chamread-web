{{--
    Compact action button for table rows and small cards (see "Dashboard
    buttons" in resources/css/app.css). For page-level buttons use <x-button>.

    Props:
      variant  view (default) | edit | delete | success | warning | neutral
      href     Renders an <a> when given, otherwise a <button>
      type     Button type when no href (default "button")
      icon     Optional lucide icon name shown before the label

    Example:
      <x-micro-button variant="view" icon="eye" :href="route('readings.accounts.show', $account)">View</x-micro-button>
--}}
@props([
    'variant' => 'view',
    'href' => null,
    'type' => 'button',
    'icon' => null,
])

@php
    $variants = ['view', 'edit', 'delete', 'success', 'warning', 'neutral'];
    $class = 'btn-action btn-action-' . (in_array($variant, $variants, true) ? $variant : 'view');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>
        @if ($icon)
            <i data-lucide="{{ $icon }}"></i>
        @endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($class) }}>
        @if ($icon)
            <i data-lucide="{{ $icon }}"></i>
        @endif
        <span>{{ $slot }}</span>
    </button>
@endif

{{-- TODO: None --}}

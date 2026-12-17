{{--
    Page-level button or button-styled link (see "Dashboard buttons" in resources/css/app.css).

    Props:
      variant  primary (default) | outline | secondary | danger | success | warning
      size     md (default) | sm
      href     Renders an <a> when given, otherwise a <button>
      type     Button type when no href (default "button")
      icon     Optional lucide icon name shown before the label

    Example:
      <x-button variant="secondary" icon="arrow-left" :href="route('readings.accounts.index')">Back to accounts</x-button>
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'icon' => null,
])

@php
    $variants = ['primary', 'outline', 'secondary', 'danger', 'success', 'warning'];
    $class = 'btn btn-' . (in_array($variant, $variants, true) ? $variant : 'primary') . ($size === 'sm' ? ' btn-sm' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>
        @if ($icon)
            <i data-lucide="{{ $icon }}" class="mr-2"></i>
        @endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($class) }}>
        @if ($icon)
            <i data-lucide="{{ $icon }}" class="mr-2"></i>
        @endif
        {{ $slot }}
    </button>
@endif

{{-- TODO: None --}}

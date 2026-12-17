{{-- Breeze neutral button (Cancel), styled as the dashboard's secondary button (.btn-secondary). --}}
<button {{ $attributes->merge(['type' => 'button'])->class('btn btn-secondary') }}>
    {{ $slot }}
</button>

{{-- TODO: None --}}

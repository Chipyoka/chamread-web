{{-- Breeze destructive submit button, styled as the dashboard's danger button (.btn-danger). --}}
<button {{ $attributes->merge(['type' => 'submit'])->class('btn btn-danger') }}>
    {{ $slot }}
</button>

{{-- TODO: None --}}

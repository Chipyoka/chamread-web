{{-- Breeze form submit button, styled as the dashboard's primary button (.btn-primary). --}}
<button {{ $attributes->merge(['type' => 'submit'])->class('btn btn-primary') }}>
    {{ $slot }}
</button>

{{-- TODO: None --}}

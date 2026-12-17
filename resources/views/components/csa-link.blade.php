{{--
    CSA name linked to the CSA's profile (readings.csas.show).

    Props:
      csa       User model, or null; linked only when its role is CSA
      id        CSA user id, when no model is loaded
      name      Name to show with id
      fallback  Text when there is no CSA (default "-")

    Users with another role are shown as plain text: the CSA profile route
    returns 404 for them.

    Examples:
      <x-csa-link :csa="$reading->csa" />
      <x-csa-link :id="$upload['csa_id']" :name="$upload['csa_name']" />
--}}
@props([
    'csa' => null,
    'id' => null,
    'name' => null,
    'fallback' => '-',
])

@php
    $name = $csa?->name ?? $name;
    $csaId = $csa ? ($csa->role === 'CSA' ? $csa->id : null) : $id;
@endphp

@if ($csaId && filled($name))
    <a href="{{ route('readings.csas.show', $csaId) }}" {{ $attributes->class('link') }}>{{ $name }}</a>
@else
    <span {{ $attributes }}>{{ filled($name) ? $name : $fallback }}</span>
@endif

{{-- TODO: None --}}

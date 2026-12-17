{{--
    Account number linked to the account's page (readings.accounts.show).

    Props:
      account   CustomerAccount model, or null
      number    Account number, when no model is loaded; links through
                readings.accounts.by-number, which looks the account up
      fallback  Text when there is no account number (default "-")

    Examples:
      <x-account-link :account="$reading->account" />
      <x-account-link :number="$issue->account_number" />
--}}
@props([
    'account' => null,
    'number' => null,
    'fallback' => '-',
])

@php
    $number = $account?->account_number ?? $number;
    $href = match (true) {
        $account !== null => route('readings.accounts.show', $account),
        filled($number) => route('readings.accounts.by-number', ['accountNumber' => $number]),
        default => null,
    };
@endphp

@if ($href && filled($number))
    <a href="{{ $href }}" {{ $attributes->class('link') }}>{{ $number }}</a>
@else
    <span {{ $attributes }}>{{ $fallback }}</span>
@endif

{{-- TODO: None --}}

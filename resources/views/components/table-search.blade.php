{{--
    Filter bar for tables without server-side filters: a search box that hides
    the rows of the next .data-table in the same card that do not contain the
    typed text (resources/js/ui.js, data-table-filter). Extra filter controls
    can go in the slot.

    Props:
      placeholder  Search box placeholder
      paginated    The table shows one page of results; says so in the placeholder

    Example:
      <x-table-search placeholder="Search zones..." />
--}}
@props([
    'placeholder' => 'Search...',
    'paginated' => false,
])

<div {{ $attributes->class('filter-bar') }} data-table-filter>
    <div class="relative flex-1 max-w-xs">
        <i data-lucide="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
        <input
            type="search"
            class="filter-input w-full pl-8"
            placeholder="{{ $placeholder }}{{ $paginated ? ' (this page)' : '' }}"
            aria-label="{{ $placeholder }}"
            autocomplete="off"
        >
    </div>

    {{ $slot }}

    <span class="text-[10px] bg-gray-100 text-gray-500 px-2 py-0.5 rounded-full" data-table-filter-count hidden></span>
</div>

{{-- TODO: None --}}

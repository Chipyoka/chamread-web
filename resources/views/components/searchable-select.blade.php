{{--
    Typeable select: type to filter the options, pick with the mouse or the
    arrow keys and Enter. Posts the chosen id under `name`, like a <select>.
    Behaviour lives in resources/js/ui.js (searchSelect).

    Props:
      name            Field name of the posted value
      options         iterable of ['id' => ..., 'label' => ...], or an id => label map
      selected        Initially selected id
      placeholder     Input placeholder
      emptyLabel      Adds a "no value" option first (e.g. "All Zones"), for filters
      required        Require a choice before the form submits
      submitOnChange  Submit the enclosing form when a different option is chosen
      inputClass      Classes for the text input (defaults to the form input style)
      id              Id of the text input, for <label for>

    Example (filter bar):
      <x-searchable-select name="zone" :options="$zones->pluck('name', 'id')" :selected="request('zone')"
          empty-label="All Zones" placeholder="All Zones" submit-on-change input-class="filter-input w-48" />
--}}
@props([
    'name',
    'options' => [],
    'selected' => null,
    'placeholder' => 'Type to search...',
    'emptyLabel' => null,
    'required' => false,
    'submitOnChange' => false,
    'inputClass' => 'form-input',
    'id' => null,
])

@php
    $items = collect($options)->map(fn ($option, $key) => is_array($option)
        ? ['id' => (string) $option['id'], 'label' => (string) $option['label']]
        : ['id' => (string) $key, 'label' => (string) $option]
    )->values();

    $listId = ($id ?? $name) . '_listbox';
@endphp

<div
    x-data="searchSelect({
        options: @js($items),
        selected: @js((string) ($selected ?? '')),
        emptyLabel: @js($emptyLabel),
        required: @js((bool) $required),
        submitOnChange: @js((bool) $submitOnChange),
    })"
    {{-- Focus loss rather than click-outside: modal panels stop click propagation. --}}
    x-on:focusout="if (!$el.contains($event.relatedTarget)) close()"
    {{ $attributes->class('relative') }}
>
    <input type="hidden" name="{{ $name }}" x-ref="value" :value="selectedId">

    <input
        @if ($id) id="{{ $id }}" @endif
        x-ref="search"
        type="text"
        x-model="query"
        x-on:input="onInput()"
        x-on:focus="open = true; $event.target.select()"
        x-on:click="open = true"
        x-on:keydown.arrow-down.prevent="move(1)"
        x-on:keydown.arrow-up.prevent="move(-1)"
        x-on:keydown.enter.prevent="choose()"
        x-on:keydown.escape.prevent.stop="close()"
        placeholder="{{ $placeholder }}"
        autocomplete="off"
        role="combobox"
        aria-autocomplete="list"
        aria-controls="{{ $listId }}"
        :aria-expanded="open"
        @required($required)
        class="{{ $inputClass }} pr-7"
    >
    <i data-lucide="chevrons-up-down" class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>

    <ul
        id="{{ $listId }}"
        x-ref="list"
        x-show="open"
        x-transition.opacity.duration.100ms
        style="display: none;"
        role="listbox"
        class="absolute z-30 mt-1 max-h-60 w-full min-w-[12rem] overflow-y-auto thin-scrollbar rounded-md border border-gray-200 bg-white py-1 text-xs shadow-lg"
    >
        {{-- mousedown.prevent keeps focus in the input, so choosing does not trigger focusout first. --}}
        <template x-for="(option, index) in filtered" :key="option.id">
            <li
                role="option"
                :aria-selected="String(option.id) === selectedId"
                x-on:mousedown.prevent="select(option)"
                x-on:mouseenter="highlighted = index"
                :class="index === highlighted ? 'bg-primary text-white' : (String(option.id) === selectedId ? 'text-primary font-medium' : 'text-gray-600')"
                class="cursor-pointer px-3 py-1.5"
                x-text="option.label"
            ></li>
        </template>
        <li x-show="filtered.length === 0" class="px-3 py-1.5 text-gray-400">No matches.</li>
    </ul>
</div>

{{-- TODO: None --}}

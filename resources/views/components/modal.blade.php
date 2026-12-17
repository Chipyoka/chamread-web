{{--
    Dashboard modal. Open with $dispatch('open-modal', name), close with
    $dispatch('close-modal', name) (or no name to close all).

    Props:
      name       Identifier used by open-modal / close-modal events
      size       sm (confirmations, 384px) | md (short forms, 512px, default)
                 | lg (forms and details, 672px) | xl (tables, 896px) | full (1152px)
      maxWidth   Legacy Breeze sizes (sm..4xl), mapped onto size when size is not given
      title      Header title; when given, the modal gets the standard header
                 (title, optional subtitle, close button) and a scrolling body
      subtitle   Optional line under the title
      icon       Optional lucide icon shown before the title
      closeable  Show the close button and allow Escape (default true)
      show       Open on page load (e.g. to redisplay validation errors)

    Slots:
      default    Body. Existing modals pad it themselves (<div class="p-6">).
      footer     Optional action bar pinned below the body.

    Layout: a bottom sheet on phones, centred from the sm breakpoint; the
    panel is capped at the viewport height and the body scrolls.
--}}
@props([
    'name',
    'size' => null,
    'maxWidth' => null,
    'title' => null,
    'subtitle' => null,
    'icon' => null,
    'closeable' => true,
    'show' => false,
])

@php
    $legacySizes = ['sm' => 'sm', 'md' => 'md', 'lg' => 'md', 'xl' => 'md', '2xl' => 'lg', '3xl' => 'lg', '4xl' => 'xl'];
    $size = $size ?? ($legacySizes[$maxWidth] ?? 'md');

    $sizeClass = [
        'sm' => 'sm:max-w-sm',
        'md' => 'sm:max-w-lg',
        'lg' => 'sm:max-w-2xl',
        'xl' => 'sm:max-w-4xl',
        'full' => 'sm:max-w-6xl',
    ][$size] ?? 'sm:max-w-lg';
@endphp

<div
    x-data="{
        show: @js((bool) $show),
        name: @js($name),
        closeable: @js((bool) $closeable),

        close() {
            if (!this.closeable) return;
            this.forceClose();
        },

        forceClose() {
            this.show = false;
            document.body.style.overflow = '';
        },

        openModal() {
            this.show = true;
            document.body.style.overflow = 'hidden';
        }
    }"
    x-init="if (show) document.body.style.overflow = 'hidden'"
    x-on:open-modal.window="if ($event.detail === name) openModal()"
    x-on:close-modal.window="if (!$event.detail || $event.detail === name) forceClose()"
    x-on:keydown.escape.window="show && close()"
    x-show="show"
    @unless($show) style="display: none;" @endunless
    class="fixed inset-0 z-50"
    role="dialog"
    aria-modal="true"
>
    {{-- Backdrop --}}
    <div
        x-show="show"
        x-transition:enter="transition-opacity duration-300 ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity duration-200 ease-in"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/50 backdrop-blur-sm"
    ></div>

    <div class="fixed inset-0 flex items-end sm:items-center justify-center sm:p-4">
        <div
            x-show="show"
            x-transition:enter="transition duration-300 ease-out"
            x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
            x-transition:leave="transition duration-200 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
            x-on:click.stop
            class="relative flex flex-col w-full {{ $sizeClass }} max-h-[92dvh] sm:max-h-[90dvh] bg-white rounded-t-xl sm:rounded-xl shadow-2xl border border-gray-100"
        >
            @if ($title)
                <div class="flex items-start justify-between gap-4 px-6 py-4 border-b border-gray-100 shrink-0">
                    <div class="flex items-start gap-3 min-w-0">
                        @if ($icon)
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                <i data-lucide="{{ $icon }}" class="w-4 h-4"></i>
                            </span>
                        @endif
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold text-gray-700 truncate">{{ $title }}</h2>
                            @if ($subtitle)
                                <p class="text-xs text-gray-500 mt-0.5">{{ $subtitle }}</p>
                            @endif
                        </div>
                    </div>

                    @if ($closeable)
                        <button type="button" x-on:click="close()" class="p-1 -mr-1 rounded-full text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition" aria-label="Close">
                            <i data-lucide="x" class="h-5 w-5"></i>
                        </button>
                    @endif
                </div>
            @elseif ($closeable)
                <button type="button" x-on:click="close()" class="absolute top-4 right-4 p-1 rounded-full text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition z-10" aria-label="Close">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            @endif

            <div class="flex-1 overflow-y-auto thin-scrollbar">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="flex flex-wrap justify-end gap-2 px-6 py-3 bg-gray-50 border-t border-gray-100 rounded-b-xl shrink-0">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
</div>

{{-- TODO: None --}}

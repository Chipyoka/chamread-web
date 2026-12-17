{{--
    The dashboard's confirm/alert dialog, rendered once in layouts/app.

    Opened from JavaScript with window.appConfirm() / window.appAlert(), or by
    adding data-confirm="message" to a form or submit button (resources/js/ui.js).
    Icons are inline SVG because lucide only converts icons present at page load.
--}}
<div
    x-data
    x-show="$store.dialog.open"
    x-on:keydown.escape.window="$store.dialog.open && $store.dialog.answer(false)"
    style="display: none;"
    class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center p-4"
    role="alertdialog"
    aria-modal="true"
    aria-labelledby="app-dialog-title"
    aria-describedby="app-dialog-message"
>
    <div
        x-show="$store.dialog.open"
        x-transition.opacity.duration.200ms
        x-on:click="$store.dialog.kind === 'alert' ? $store.dialog.answer(true) : $store.dialog.answer(false)"
        class="fixed inset-0 bg-black/50 backdrop-blur-sm"
    ></div>

    <div
        x-show="$store.dialog.open"
        x-transition:enter="transition duration-200 ease-out"
        x-transition:enter-start="opacity-0 translate-y-2 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="transition duration-150 ease-in"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-effect="if ($store.dialog.open) $nextTick(() => $refs.confirm.focus())"
        class="relative w-full max-w-sm bg-white rounded-lg shadow-xl border border-gray-100"
    >
        <div class="flex gap-3 p-5">
            <div
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full"
                :class="{
                    'bg-red-50 text-red-600': $store.dialog.variant === 'danger',
                    'bg-amber-50 text-amber-600': $store.dialog.variant === 'warning',
                    'bg-primary/10 text-primary': !['danger', 'warning'].includes($store.dialog.variant),
                }"
            >
                <svg x-show="$store.dialog.kind === 'confirm'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>
                </svg>
                <svg x-show="$store.dialog.kind === 'alert'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/>
                </svg>
            </div>

            <div class="min-w-0 pt-1">
                <h2 id="app-dialog-title" class="text-sm font-semibold text-gray-700" x-text="$store.dialog.title"></h2>
                <p id="app-dialog-message" class="mt-1 text-xs text-gray-500 whitespace-pre-line break-words" x-text="$store.dialog.message"></p>
            </div>
        </div>

        <div class="flex justify-end gap-2 px-5 py-3 bg-gray-50 border-t border-gray-100 rounded-b-lg">
            <button
                type="button"
                x-show="$store.dialog.kind === 'confirm'"
                x-on:click="$store.dialog.answer(false)"
                class="btn btn-secondary btn-sm"
                x-text="$store.dialog.cancelText"
            ></button>
            <button
                type="button"
                x-ref="confirm"
                x-on:click="$store.dialog.answer(true)"
                class="btn btn-sm"
                :class="{
                    'btn-danger': $store.dialog.variant === 'danger',
                    'btn-warning': $store.dialog.variant === 'warning',
                    'btn-primary': !['danger', 'warning'].includes($store.dialog.variant),
                }"
                x-text="$store.dialog.confirmText"
            ></button>
        </div>
    </div>
</div>

{{-- TODO: None --}}

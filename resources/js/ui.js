/**
 * Shared dashboard UI behaviour: the typeable select (searchSelect) and the
 * confirm/alert dialog that replaces window.confirm()/window.alert().
 *
 * Registered before Alpine.start() in app.js.
 */

/**
 * @typedef {{ id: (string|number), label: string }} SelectOption
 */

/**
 * Typeable select: a text input that filters a list of options and keeps the
 * chosen id in a hidden input, so it posts like a <select>.
 *
 * Rendered by resources/views/components/searchable-select.blade.php.
 *
 * @param {Object} config
 * @param {SelectOption[]} config.options
 * @param {string} config.selected       Initially selected id, '' for none.
 * @param {string|null} config.emptyLabel Label of a "no value" option (e.g. "All Zones"), or null for none.
 * @param {boolean} config.required     Block form submission until an option is chosen.
 * @param {boolean} config.submitOnChange Submit the enclosing form when an option is chosen.
 */
export function searchSelect({ options, selected, emptyLabel = null, required = false, submitOnChange = false }) {
    return {
        options: emptyLabel === null ? options : [{ id: '', label: emptyLabel }, ...options],
        selectedId: String(selected ?? ''),
        query: '',
        open: false,
        highlighted: 0,

        init() {
            this.query = this.labelFor(this.selectedId);
            this.$nextTick(() => this.syncValidity());
        },

        labelFor(id) {
            const option = this.options.find(o => String(o.id) === id);

            return option && option.id !== '' ? option.label : '';
        },

        /** Options whose label contains the query, case-insensitively. */
        get filtered() {
            const q = this.query.trim().toLowerCase();

            return q === '' ? this.options : this.options.filter(o => o.label.toLowerCase().includes(q));
        },

        /** Typing clears the previous choice until a new option is picked. */
        onInput() {
            this.selectedId = '';
            this.open = true;
            this.highlighted = 0;
            this.syncValidity();
        },

        select(option) {
            const changed = String(option.id) !== this.selectedId;

            this.selectedId = String(option.id);
            this.query = this.labelFor(this.selectedId);
            this.open = false;
            this.syncValidity();

            this.$nextTick(() => {
                this.$refs.value.dispatchEvent(new Event('change', { bubbles: true }));

                if (submitOnChange && changed) {
                    this.$root.closest('form')?.requestSubmit();
                }
            });
        },

        /** Closing without a choice restores the selected label (or clears an invalid query). */
        close() {
            this.open = false;
            this.query = this.labelFor(this.selectedId);
        },

        /**
         * Moves the keyboard highlight, wrapping at both ends; opens the list first if closed.
         *
         * @param {number} step 1 for down, -1 for up.
         */
        move(step) {
            if (!this.open) {
                this.open = true;
                return;
            }

            const count = this.filtered.length;
            if (count === 0) return;

            this.highlighted = (this.highlighted + step + count) % count;
            this.$nextTick(() => this.$refs.list
                .querySelectorAll('[role=option]')[this.highlighted]
                ?.scrollIntoView({ block: 'nearest' }));
        },

        /** Enter: choose the highlighted option. */
        choose() {
            const option = this.filtered[this.highlighted];
            if (this.open && option) this.select(option);
        },

        syncValidity() {
            this.$refs.search.setCustomValidity(required && !this.selectedId ? 'Please choose an option from the list.' : '');
        },
    };
}

/**
 * State of the single dialog rendered by components/dialog.blade.php.
 * Use window.appConfirm() / window.appAlert() rather than this store directly.
 */
const dialogStore = {
    open: false,
    kind: 'confirm',
    title: '',
    message: '',
    confirmText: 'Confirm',
    cancelText: 'Cancel',
    variant: 'primary',
    resolve: null,

    show(kind, options) {
        // A dialog opened while another is showing answers the first one with "cancel".
        this.resolve?.(false);

        Object.assign(this, {
            kind,
            title: options.title ?? (kind === 'alert' ? 'Notice' : 'Please confirm'),
            message: options.message ?? '',
            confirmText: options.confirmText ?? (kind === 'alert' ? 'OK' : 'Confirm'),
            cancelText: options.cancelText ?? 'Cancel',
            variant: options.variant ?? 'primary',
            open: true,
        });

        return new Promise(resolve => { this.resolve = resolve; });
    },

    answer(value) {
        const resolve = this.resolve;

        this.resolve = null;
        this.open = false;
        resolve?.(value);
    },
};

/** @param {string|Object} options A message, or { title, message, confirmText, cancelText, variant } */
const normalise = options => (typeof options === 'string' ? { message: options } : options ?? {});

/**
 * Ask the user to confirm. Resolves true for confirm, false for cancel/escape.
 *
 * @param {string|{title?: string, message: string, confirmText?: string, cancelText?: string, variant?: 'primary'|'danger'|'warning'}} options
 * @returns {Promise<boolean>}
 */
window.appConfirm = options => window.Alpine.store('dialog').show('confirm', normalise(options));

/**
 * Show a message with a single OK button. Resolves when it is dismissed.
 *
 * @param {string|{title?: string, message: string, confirmText?: string, variant?: string}} options
 * @returns {Promise<void>}
 */
window.appAlert = options => window.Alpine.store('dialog').show('alert', normalise(options)).then(() => undefined);

/**
 * Forms and submit buttons with data-confirm="message" ask through the dialog
 * before submitting. Optional: data-confirm-title, data-confirm-button,
 * data-confirm-variant (primary | danger | warning).
 *
 * Runs in the capture phase so other submit listeners (the page loader) only
 * see the submission once it is confirmed.
 */
function interceptConfirmedSubmits() {
    document.addEventListener('submit', event => {
        const form = event.target;
        const submitter = event.submitter;
        const source = submitter?.hasAttribute('data-confirm') ? submitter : form;

        if (!(form instanceof HTMLFormElement) || !source.hasAttribute('data-confirm') || form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        window.appConfirm({
            message: source.getAttribute('data-confirm') || 'Are you sure?',
            title: source.getAttribute('data-confirm-title') ?? undefined,
            confirmText: source.getAttribute('data-confirm-button') ?? undefined,
            variant: source.getAttribute('data-confirm-variant') ?? undefined,
        }).then(confirmed => {
            if (!confirmed) return;

            form.dataset.confirmed = '1';
            form.requestSubmit(submitter && form.contains(submitter) ? submitter : undefined);
        });
    }, true);
}

/**
 * Client-side table search for components/table-search.blade.php: hides the
 * rows of the first .data-table after the bar (in the same parent) whose text
 * does not contain the query. Delegated, so rows added later are covered too.
 */
function filterTablesOnSearch() {
    document.addEventListener('input', event => {
        const bar = event.target.closest?.('[data-table-filter]');
        if (!bar || event.target.type !== 'search') return;

        const table = bar.parentElement.querySelector('table.data-table');
        if (!table) return;

        const query = event.target.value.trim().toLowerCase();
        const rows = [...table.tBodies].flatMap(body => [...body.rows]);
        let shown = 0;

        rows.forEach(row => {
            const match = query === '' || row.textContent.toLowerCase().includes(query)
                || [...row.querySelectorAll('input, select')].some(field => String(field.value).toLowerCase().includes(query));

            row.hidden = !match;
            if (match) shown++;
        });

        const count = bar.querySelector('[data-table-filter-count]');
        count.hidden = query === '';
        count.textContent = `${shown} of ${rows.length} rows`;
    });
}

/** @param {import('alpinejs').Alpine} Alpine */
export function registerUi(Alpine) {
    Alpine.data('searchSelect', searchSelect);
    Alpine.store('dialog', dialogStore);
    interceptConfirmedSubmits();
    filterTablesOnSearch();
}

// TODO: None

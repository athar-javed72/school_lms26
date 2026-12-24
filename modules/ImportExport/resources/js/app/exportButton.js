import Alpine from '../../../../../resources/js/bootstrap/alpine';

function parseFilters(raw) {
    if (!raw) {
        return {};
    }

    try {
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

Alpine.data('importExportButton', () => ({
    open: false,
    submitting: false,
    loading: false,
    format: 'xlsx',
    message: '',
    error: '',
    items: [],
    actionUrl: '',
    recentUrl: '',
    exportType: '',
    filters: {},
    queuedText: 'Export queued.',
    errorText: 'Could not queue export.',

    init() {
        this.actionUrl = this.$el.dataset.action || '';
        this.recentUrl = this.$el.dataset.recentUrl || '';
        this.exportType = this.$el.dataset.exportType || '';
        this.filters = parseFilters(this.$el.dataset.filters);
        this.queuedText = this.$el.dataset.queuedText || this.queuedText;
        this.errorText = this.$el.dataset.errorText || this.errorText;
    },

    show() {
        this.open = true;
        this.message = '';
        this.error = '';
        this.loadRecent();
    },

    close() {
        this.open = false;
    },

    async loadRecent() {
        if (!this.recentUrl) {
            return;
        }

        this.loading = true;
        try {
            const response = await fetch(this.recentUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (response.ok) {
                const payload = await response.json();
                this.items = Array.isArray(payload.items) ? payload.items : [];
            }
        } catch {
            // Leave existing list untouched on transient network failure.
        } finally {
            this.loading = false;
        }
    },

    async submit() {
        if (this.submitting || !this.actionUrl) {
            return;
        }

        this.submitting = true;
        this.message = '';
        this.error = '';

        const tokenMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = tokenMeta ? tokenMeta.getAttribute('content') : '';

        try {
            const body = {
                export_type: this.exportType,
                format: this.format,
                filters: this.filters,
                ...this.filters,
            };

            const response = await fetch(this.actionUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });

            if (response.ok) {
                this.message = this.queuedText;
                await this.loadRecent();
            } else {
                this.error = this.errorText;
            }
        } catch {
            this.error = this.errorText;
        } finally {
            this.submitting = false;
        }
    },

    get hasMessage() {
        return this.message !== '';
    },

    get hasError() {
        return this.error !== '';
    },

    get hasItems() {
        return this.items.length > 0;
    },
}));

import Alpine from '../../../../../resources/js/bootstrap/alpine';

function parseJson(raw, fallback) {
    if (!raw) {
        return fallback;
    }

    try {
        return JSON.parse(raw);
    } catch {
        return fallback;
    }
}

Alpine.data('importExportMapper', () => ({
    required: {},
    selected: {},
    mappedLabel: 'Mapped',
    ignoredLabel: 'Ignored',

    init() {
        this.required = parseJson(this.$el.dataset.required, {});
        this.mappedLabel = this.$el.dataset.mappedLabel || this.mappedLabel;
        this.ignoredLabel = this.$el.dataset.ignoredLabel || this.ignoredLabel;

        const selects = this.$el.querySelectorAll('select[data-map-select]');
        const next = {};
        selects.forEach((select) => {
            next[select.dataset.mapSelect] = select.value || '';
        });
        this.selected = next;
    },

    onChange(event) {
        const select = event.currentTarget;
        const header = select.dataset.mapSelect;
        if (!header) {
            return;
        }

        this.selected = {
            ...this.selected,
            [header]: select.value || '',
        };
    },

    isMapped() {
        const host = this.$el ? this.$el.closest('[data-header-key]') : null;
        const key = host ? host.dataset.headerKey : '';
        return Boolean(key && this.selected[key]);
    },

    isIgnored() {
        return !this.isMapped();
    },

    get missingList() {
        const used = new Set(Object.values(this.selected).filter((v) => v !== ''));
        const missing = [];
        for (const [key, label] of Object.entries(this.required)) {
            if (!used.has(key)) {
                missing.push(label);
            }
        }
        return missing;
    },

    get hasMissing() {
        return this.missingList.length > 0;
    },

    get missingText() {
        return this.missingList.join(', ');
    },
}));

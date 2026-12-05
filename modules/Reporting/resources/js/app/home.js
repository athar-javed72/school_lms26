import Alpine from '../../../../../resources/js/bootstrap/alpine';

Alpine.data('reportingHome', () => ({
    widgets: [],
    init() {
        const raw = this.$root.dataset.widgets ?? '[]';
        let parsed = [];
        try {
            parsed = JSON.parse(raw);
        } catch (error) {
            parsed = [];
        }
        this.widgets = parsed.map((widget) => ({
            key: widget.key,
            title: widget.title,
            url: widget.url,
            loading: true,
            empty: false,
            message: '',
            as_of: '',
            steps: [],
            lines: [],
        }));
        this.widgets.forEach((widget, index) => {
            fetch(widget.url, { headers: { Accept: 'application/json' } })
                .then((response) => (response.ok ? response.json() : Promise.reject(response)))
                .then((payload) => {
                    const body = payload.body ?? {};
                    const lines = [];
                    if (Array.isArray(body.lines)) {
                        body.lines.forEach((row) => {
                            lines.push({
                                label: row.label ?? '',
                                value: row.value === undefined || row.value === null ? '' : String(row.value),
                            });
                        });
                    } else if (body.counts && typeof body.counts === 'object') {
                        Object.entries(body.counts).forEach(([label, value]) => {
                            lines.push({ label, value: String(value) });
                        });
                    } else if (typeof body.count === 'number') {
                        lines.push({ label: '', value: String(body.count) });
                    }

                    const steps = Array.isArray(body.steps) ? body.steps : [];
                    if (Array.isArray(body.items)) {
                        body.items.forEach((item) => {
                            steps.push({
                                key: item.key,
                                label: `${item.label} ${item.count}`,
                            });
                        });
                    }

                    this.widgets[index].loading = false;
                    this.widgets[index].lines = lines;
                    this.widgets[index].steps = steps;
                    this.widgets[index].message = typeof body.message === 'string' ? body.message : '';
                    this.widgets[index].as_of = payload.as_of ?? '';
                    this.widgets[index].empty = Boolean(payload.empty) && lines.length === 0 && steps.length === 0;
                })
                .catch(() => {
                    this.widgets[index].loading = false;
                    this.widgets[index].empty = true;
                });
        });
    },
}));

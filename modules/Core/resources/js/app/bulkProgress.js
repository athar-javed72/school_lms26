import Alpine from '../../../../../resources/js/bootstrap/alpine';

Alpine.data('coreBulkProgress', () => ({
    status: '',
    processed: 0,
    total: 0,
    failed: 0,
    loading: true,
    init() {
        const root = this.$root;
        this.status = root.dataset.status ?? '';
        this.processed = Number(root.dataset.processed ?? 0);
        this.total = Number(root.dataset.total ?? 0);
        this.failed = Number(root.dataset.failed ?? 0);
        const url = root.dataset.url;
        if (!url) {
            this.loading = false;
            return;
        }
        fetch(url, { headers: { Accept: 'application/json' } })
            .then((response) => response.json())
            .then((payload) => {
                this.status = payload.status ?? this.status;
                this.processed = payload.processed_items ?? this.processed;
                this.total = payload.total_items ?? this.total;
                this.failed = payload.failed_items ?? this.failed;
            })
            .finally(() => {
                this.loading = false;
            });
    },
}));

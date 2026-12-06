import Alpine from '../../../../../resources/js/bootstrap/alpine';

Alpine.data('settingsTermPreview', () => ({
    value: '',

    init() {
        this.value = this.$el.dataset.value || '';
    },
}));

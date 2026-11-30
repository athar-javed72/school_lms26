import Alpine from '@alpinejs/csp';
import focus from '@alpinejs/focus';

Alpine.plugin(focus);
window.Alpine = Alpine;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        Alpine.start();
    }, { once: true });
} else {
    queueMicrotask(() => {
        Alpine.start();
    });
}

export default Alpine;

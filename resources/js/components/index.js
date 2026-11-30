import Alpine from '../bootstrap/alpine';

let toastCounter = 0;

Alpine.data('modal', (initialOpen = null, dismissable = null) => ({
    open: false,
    dismissable: true,
    previousFocus: null,

    init() {
        const ds = this.$el ? this.$el.dataset : {};
        this.open = initialOpen !== null ? Boolean(initialOpen) : ds.open === 'true';
        this.dismissable = dismissable !== null ? Boolean(dismissable) : ds.dismissable !== 'false';
    },

    get isOpen() {
        return this.open;
    },

    get isClosed() {
        return !this.open;
    },

    show() {
        this.previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        this.open = true;
    },

    close() {
        this.open = false;
        if (this.previousFocus && typeof this.previousFocus.focus === 'function') {
            queueMicrotask(() => this.previousFocus.focus());
        }
    },

    toggle() {
        if (this.open) {
            this.close();
        } else {
            this.show();
        }
    },

    onBackdropClick() {
        if (this.dismissable) {
            this.close();
        }
    },

    onEscape() {
        if (this.dismissable && this.open) {
            this.close();
        }
    },
}));

Alpine.data('dropdown', () => ({
    open: false,

    get isOpen() {
        return this.open;
    },

    toggle() {
        this.open = !this.open;
    },

    openMenu() {
        this.open = true;
    },

    close() {
        this.open = false;
    },
}));

Alpine.data('toast', (initialItems = []) => ({
    items: Array.isArray(initialItems) ? initialItems : [],

    init() {
        window.addEventListener('darsora:toast', (event) => {
            if (event && event.detail) {
                this.push(event.detail);
            }
        });
    },

    get hasItems() {
        return this.items.length > 0;
    },

    push(payload) {
        const id = ++toastCounter;
        const timeout = typeof payload.timeout === 'number' ? payload.timeout : 5000;
        const item = {
            id,
            tone: payload.tone || 'info',
            title: payload.title || '',
            message: payload.message || '',
        };

        this.items.push(item);

        if (timeout > 0) {
            setTimeout(() => this.dismiss(id), timeout);
        }
    },

    dismiss(id) {
        this.items = this.items.filter((item) => item.id !== id);
    },

    dismissFromTrigger() {
        const host = this.$el.closest('[data-toast-id]');
        if (host && host.dataset.toastId) {
            this.dismiss(Number(host.dataset.toastId));
        }
    },
}));

Alpine.data('confirmDialog', (config = {}) => ({
    open: false,
    level: 1,
    requiredText: '',
    minReasonLength: 10,
    reason: '',
    typedText: '',
    submitting: false,
    previousFocus: null,

    init() {
        const ds = this.$el ? this.$el.dataset : {};
        this.open = config.open !== undefined ? Boolean(config.open) : ds.open === 'true';
        this.level = config.level !== undefined ? Number(config.level) : Number(ds.level || 1);
        this.requiredText = config.requiredText !== undefined ? String(config.requiredText) : String(ds.requiredText || '');
        this.minReasonLength = config.minReasonLength !== undefined ? Number(config.minReasonLength) : Number(ds.minReasonLength || 10);
    },

    get isOpen() {
        return this.open;
    },

    get needsReason() {
        return this.level >= 2;
    },

    get needsTypedCheck() {
        return this.level >= 3 && this.requiredText !== '';
    },

    get isReasonValid() {
        if (this.level < 2) {
            return true;
        }
        return this.reason.trim().length >= this.minReasonLength;
    },

    get isConfirmationValid() {
        if (this.level < 3 || this.requiredText === '') {
            return true;
        }
        return this.typedText.trim() === this.requiredText;
    },

    get canConfirm() {
        return this.isReasonValid && this.isConfirmationValid && !this.submitting;
    },

    get cannotConfirm() {
        return !this.canConfirm;
    },

    get showReasonHint() {
        return this.needsReason && !this.isReasonValid;
    },

    show() {
        this.previousFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        this.reason = '';
        this.typedText = '';
        this.submitting = false;
        this.open = true;
    },

    close() {
        this.open = false;
        if (this.previousFocus && typeof this.previousFocus.focus === 'function') {
            queueMicrotask(() => this.previousFocus.focus());
        }
    },

    onSubmit(event) {
        if (!this.canConfirm) {
            if (event && typeof event.preventDefault === 'function') {
                event.preventDefault();
            }
            return;
        }
        this.submitting = true;
    },
}));

Alpine.data('passwordReveal', () => ({
    visible: false,

    get isVisible() {
        return this.visible;
    },

    get isHidden() {
        return !this.visible;
    },

    get inputType() {
        return this.visible ? 'text' : 'password';
    },

    toggle() {
        this.visible = !this.visible;
    },
}));

Alpine.data('sidebar', () => ({
    mobileOpen: false,
    collapsed: false,

    get isMobileOpen() {
        return this.mobileOpen;
    },

    get isCollapsed() {
        return this.collapsed;
    },

    get isExpanded() {
        return !this.collapsed;
    },

    openMobile() {
        this.mobileOpen = true;
    },

    closeMobile() {
        this.mobileOpen = false;
    },

    toggleMobile() {
        this.mobileOpen = !this.mobileOpen;
    },

    toggleCollapse() {
        this.collapsed = !this.collapsed;
    },
}));

Alpine.data('dismissible', () => ({
    visible: true,

    get isVisible() {
        return this.visible;
    },

    dismiss() {
        this.visible = false;
    },
}));

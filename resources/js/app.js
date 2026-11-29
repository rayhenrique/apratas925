import Alpine from 'alpinejs';
import { initEditorialAnimations } from './animations';

/**
 * Alpine.js controla exclusivamente estado efêmero de interface (drawers, modais e toggles visuais).
 * Regras de negócio, estoque, preços e totais são sempre calculados e validados no back-end Laravel.
 */
Alpine.data('storeUi', () => ({
    mobileMenuOpen: false,
    searchOpen: false,
    cartDrawerOpen: false,

    closeAll() {
        this.mobileMenuOpen = false;
        this.searchOpen = false;
        this.cartDrawerOpen = false;
    },

    openMobileMenu() {
        this.closeAll();
        this.mobileMenuOpen = true;
    },

    openSearch() {
        this.closeAll();
        this.searchOpen = true;
        this.$nextTick(() => {
            this.$refs.quickSearchInput?.focus();
        });
    },

    openCartDrawer() {
        this.closeAll();
        this.cartDrawerOpen = true;
    },

    get hasOverlayOpen() {
        return this.mobileMenuOpen || this.searchOpen || this.cartDrawerOpen;
    },
}));

Alpine.data('catalogFilters', () => ({
    drawerOpen: false,

    open() {
        this.drawerOpen = true;
    },

    close() {
        this.drawerOpen = false;
    },
}));

Alpine.data('productDetail', (config = {}) => ({
    images: Array.isArray(config.images) ? config.images : [],
    activeImageIndex: 0,
    failedImages: {},
    variants: Array.isArray(config.variants) ? config.variants : [],
    selectedVariantId: config.defaultVariantId ?? null,
    quantity: 1,
    submitting: false,
    ctaInView: false,
    scrolledDown: false,
    _ctaObserver: null,
    _scrollHandler: null,

    init() {
        this._scrollHandler = () => {
            this.scrolledDown = window.scrollY > 140;
        };
        this._scrollHandler();
        window.addEventListener('scroll', this._scrollHandler, { passive: true });

        if ('IntersectionObserver' in window && this.$refs.primaryCta) {
            this._ctaObserver = new IntersectionObserver(
                (entries) => {
                    this.ctaInView = entries[0]?.isIntersecting ?? false;
                },
                { threshold: 0.25 },
            );
            this._ctaObserver.observe(this.$refs.primaryCta);
        }
    },

    destroy() {
        if (this._scrollHandler) {
            window.removeEventListener('scroll', this._scrollHandler);
        }
        if (this._ctaObserver) {
            this._ctaObserver.disconnect();
        }
    },

    get showStickyCta() {
        return this.scrolledDown && !this.ctaInView && Boolean(this.selectedVariant?.in_stock);
    },

    get activeImage() {
        return this.images[this.activeImageIndex] ?? null;
    },

    selectImage(index) {
        if (index >= 0 && index < this.images.length) {
            this.activeImageIndex = index;
        }
    },

    markImageFailed(index) {
        this.failedImages = { ...this.failedImages, [index]: true };
    },

    get selectedVariant() {
        return this.variants.find((variant) => Number(variant.id) === Number(this.selectedVariantId)) ?? null;
    },

    get selectedMax() {
        const variant = this.selectedVariant;
        if (!variant || !variant.in_stock) {
            return 1;
        }

        return Math.max(1, Number(variant.max_quantity) || 1);
    },

    selectVariant(id) {
        const variant = this.variants.find((item) => Number(item.id) === Number(id));
        if (!variant || !variant.in_stock) {
            return;
        }

        this.selectedVariantId = Number(variant.id);
        this.clampQuantity();
    },

    increment() {
        const next = (parseInt(this.quantity, 10) || 1) + 1;
        this.quantity = Math.min(this.selectedMax, next);
    },

    decrement() {
        const prev = (parseInt(this.quantity, 10) || 1) - 1;
        this.quantity = Math.max(1, prev);
    },

    clampQuantity() {
        const parsed = parseInt(this.quantity, 10);
        if (Number.isNaN(parsed) || parsed < 1) {
            this.quantity = 1;
            return;
        }

        this.quantity = Math.min(this.selectedMax, parsed);
    },

    handleSubmit() {
        const variant = this.selectedVariant;
        if (!variant || !variant.in_stock) {
            return;
        }

        this.clampQuantity();
        this.submitting = true;
    },
}));

Alpine.data('checkoutForm', (initial = {}) => ({
    phone: initial.phone ?? '',
    zip: initial.zip ?? '',
    submitting: false,
    _resetTimer: null,
    _pageShowHandler: null,

    init() {
        this.phone = this.formatPhone(this.phone);
        this.zip = this.formatZip(this.zip);
        this._pageShowHandler = () => {
            this.submitting = false;
        };
        window.addEventListener('pageshow', this._pageShowHandler);
    },

    destroy() {
        if (this._pageShowHandler) {
            window.removeEventListener('pageshow', this._pageShowHandler);
        }
        if (this._resetTimer) {
            clearTimeout(this._resetTimer);
        }
    },

    formatPhone(raw) {
        let digits = String(raw ?? '').replace(/\D+/g, '');
        if (digits.startsWith('55') && digits.length >= 12) {
            digits = digits.slice(2);
        }
        digits = digits.slice(0, 11);

        if (digits.length === 0) {
            return '';
        }
        if (digits.length <= 2) {
            return `(${digits}`;
        }
        if (digits.length <= 6) {
            return `(${digits.slice(0, 2)}) ${digits.slice(2)}`;
        }
        if (digits.length <= 10) {
            return `(${digits.slice(0, 2)}) ${digits.slice(2, 6)}-${digits.slice(6)}`;
        }

        return `(${digits.slice(0, 2)}) ${digits.slice(2, 7)}-${digits.slice(7, 11)}`;
    },

    formatZip(raw) {
        const digits = String(raw ?? '').replace(/\D+/g, '').slice(0, 8);
        if (digits.length <= 5) {
            return digits;
        }

        return `${digits.slice(0, 5)}-${digits.slice(5, 8)}`;
    },

    handlePhoneInput(event) {
        this.phone = this.formatPhone(event?.target?.value ?? '');
        if (event?.target) {
            event.target.value = this.phone;
        }
    },

    handleZipInput(event) {
        this.zip = this.formatZip(event?.target?.value ?? '');
        if (event?.target) {
            event.target.value = this.zip;
        }
    },

    onSubmit(event) {
        if (this.submitting) {
            event.preventDefault();
            return;
        }

        if (typeof event.target?.checkValidity === 'function' && !event.target.checkValidity()) {
            return;
        }

        this.submitting = true;
        if (this._resetTimer) {
            clearTimeout(this._resetTimer);
        }
        this._resetTimer = setTimeout(() => {
            this.submitting = false;
        }, 12000);
    },
}));

Alpine.data('copyText', (value = null) => ({
    copied: false,
    failed: false,
    _timer: null,

    async copy() {
        const target = value !== null && value !== undefined ? String(value) : window.location.href;
        this.failed = false;

        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(target);
            } else {
                const textarea = document.createElement('textarea');
                textarea.value = target;
                textarea.setAttribute('readonly', '');
                textarea.style.position = 'fixed';
                textarea.style.opacity = '0';
                document.body.appendChild(textarea);
                textarea.select();
                const ok = document.execCommand('copy');
                document.body.removeChild(textarea);
                if (!ok) {
                    throw new Error('copy-failed');
                }
            }

            this.copied = true;
            if (this._timer) {
                clearTimeout(this._timer);
            }
            this._timer = setTimeout(() => {
                this.copied = false;
            }, 2500);
        } catch {
            this.failed = true;
        }
    },
}));

Alpine.data('adminUi', () => ({
    sidebarOpen: false,
    confirmOpen: false,
    confirmTitle: '',
    confirmMessage: '',
    confirmActionLabel: 'Confirmar',
    confirmDanger: true,
    _pendingForm: null,

    openSidebar() {
        this.sidebarOpen = true;
    },

    closeSidebar() {
        this.sidebarOpen = false;
    },

    requestConfirm(form, options = {}) {
        if (!form) {
            return;
        }

        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
            form.reportValidity?.();
            return;
        }

        this._pendingForm = form;
        this.confirmTitle = options.title || 'Confirmar ação';
        this.confirmMessage = options.message || 'Deseja prosseguir com esta operação?';
        this.confirmActionLabel = options.actionLabel || 'Confirmar';
        this.confirmDanger = options.danger !== false;
        this.confirmOpen = true;
    },

    cancelConfirm() {
        this.confirmOpen = false;
        this._pendingForm = null;
    },

    proceedConfirm() {
        const form = this._pendingForm;
        this.confirmOpen = false;
        this._pendingForm = null;

        if (form) {
            form.submit();
        }
    },

    closeAll() {
        this.sidebarOpen = false;
        this.cancelConfirm();
    },

    get hasOverlayOpen() {
        return this.sidebarOpen || this.confirmOpen;
    },
}));

Alpine.data('imageUploadPreview', () => ({
    previewUrl: null,
    fileName: '',
    fileSize: '',

    onFileChange(event) {
        this.revoke();
        const file = event?.target?.files?.[0];
        if (!file) {
            this.fileName = '';
            this.fileSize = '';
            return;
        }

        this.fileName = file.name;
        this.fileSize = file.size >= 1024 * 1024
            ? `${(file.size / (1024 * 1024)).toFixed(2)} MB`
            : `${Math.max(1, Math.round(file.size / 1024))} KB`;

        if (typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
            this.previewUrl = URL.createObjectURL(file);
        }
    },

    clear(inputRef) {
        this.revoke();
        this.fileName = '';
        this.fileSize = '';
        if (inputRef) {
            inputRef.value = '';
        }
    },

    revoke() {
        if (this.previewUrl && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
            URL.revokeObjectURL(this.previewUrl);
        }
        this.previewUrl = null;
    },

    destroy() {
        this.revoke();
    },
}));

Alpine.data('dsShowcase', () => ({
    stressMode: false,
    demoDrawerOpen: false,
    demoModalOpen: false,

    closeOverlays() {
        this.demoDrawerOpen = false;
        this.demoModalOpen = false;
    },
}));

window.Alpine = Alpine;
Alpine.start();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        initEditorialAnimations();
    });
} else {
    initEditorialAnimations();
}

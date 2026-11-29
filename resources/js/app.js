import Alpine from 'alpinejs';
import { activateOverlayFocusTrap, resetAllOverlayScrollLocks } from './focus-trap';
import {
    applyMaskPreservingCursor,
    formatBrazilianPhone,
    formatBrazilianZip,
    handleMaskBackspaceKeydown,
} from './masks';

/**
 * Alpine.js controla exclusivamente estado efêmero de interface (drawers, modais, máscaras visuais e previews).
 * Regras de negócio, estoque, preços e totais são sempre calculados e validados no back-end Laravel.
 */
Alpine.data('storeUi', () => ({
    mobileMenuOpen: false,
    searchOpen: false,
    cartDrawerOpen: false,
    _releaseTrap: null,
    _pageShowHandler: null,

    init() {
        this._pageShowHandler = (event) => {
            if (event.persisted) {
                this.closeAll({ restoreFocus: false });
                resetAllOverlayScrollLocks();
            }
        };
        window.addEventListener('pageshow', this._pageShowHandler);
    },

    destroy() {
        if (this._pageShowHandler) {
            window.removeEventListener('pageshow', this._pageShowHandler);
        }
        this._releaseActiveTrap({ restoreFocus: false });
    },

    _releaseActiveTrap(options = {}) {
        if (this._releaseTrap) {
            const release = this._releaseTrap;
            this._releaseTrap = null;
            release(options);
        }
    },

    _trapById(elementId, initialFocus = null) {
        this.$nextTick(() => {
            const el = document.getElementById(elementId);
            if (el) {
                this._releaseTrap = activateOverlayFocusTrap(el, { initialFocus });
            }
        });
    },

    closeAll(options = {}) {
        this.mobileMenuOpen = false;
        this.searchOpen = false;
        this.cartDrawerOpen = false;
        this._releaseActiveTrap(options);
    },

    openMobileMenu() {
        this.closeAll({ restoreFocus: false });
        this.mobileMenuOpen = true;
        this._trapById('mobile-navigation-drawer');
    },

    openSearch() {
        this.closeAll({ restoreFocus: false });
        this.searchOpen = true;
        this.$nextTick(() => {
            const container = document.getElementById('quick-search-modal');
            if (container) {
                this._releaseTrap = activateOverlayFocusTrap(container, {
                    initialFocus: this.$refs.quickSearchInput ?? null,
                });
            }
        });
    },

    openCartDrawer() {
        this.closeAll({ restoreFocus: false });
        this.cartDrawerOpen = true;
        this._trapById('cart-drawer');
    },

    get hasOverlayOpen() {
        return this.mobileMenuOpen || this.searchOpen || this.cartDrawerOpen;
    },
}));

Alpine.data('catalogFilters', () => ({
    drawerOpen: false,
    _releaseTrap: null,
    _pageShowHandler: null,

    init() {
        this._pageShowHandler = (event) => {
            if (event.persisted) {
                this.close({ restoreFocus: false });
            }
        };
        window.addEventListener('pageshow', this._pageShowHandler);
    },

    destroy() {
        if (this._pageShowHandler) {
            window.removeEventListener('pageshow', this._pageShowHandler);
        }
        this.close({ restoreFocus: false });
    },

    open() {
        this.drawerOpen = true;
        this.$nextTick(() => {
            const drawer = document.getElementById('catalog-filters-drawer');
            if (drawer) {
                this._releaseTrap = activateOverlayFocusTrap(drawer);
            }
        });
    },

    close(options = {}) {
        this.drawerOpen = false;
        if (this._releaseTrap) {
            const release = this._releaseTrap;
            this._releaseTrap = null;
            release(options);
        }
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
    _pageShowHandler: null,

    init() {
        this._scrollHandler = () => {
            this.scrolledDown = window.scrollY > 140;
        };
        this._scrollHandler();
        window.addEventListener('scroll', this._scrollHandler, { passive: true });

        this._pageShowHandler = () => {
            this.submitting = false;
        };
        window.addEventListener('pageshow', this._pageShowHandler);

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
        if (this._pageShowHandler) {
            window.removeEventListener('pageshow', this._pageShowHandler);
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
    phone: '',
    zip: '',
    submitting: false,
    _resetTimer: null,
    _pageShowHandler: null,

    init() {
        this.phone = formatBrazilianPhone(initial.phone ?? '');
        this.zip = formatBrazilianZip(initial.zip ?? '');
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

    handlePhoneInput(event) {
        this.phone = applyMaskPreservingCursor(event?.target, formatBrazilianPhone, {
            stripBrazilCountryCode: true,
        });
    },

    handlePhoneKeydown(event) {
        const next = handleMaskBackspaceKeydown(event, formatBrazilianPhone, {
            stripBrazilCountryCode: true,
        });
        if (next !== null) {
            this.phone = next;
        }
    },

    handleZipInput(event) {
        this.zip = applyMaskPreservingCursor(event?.target, formatBrazilianZip);
    },

    handleZipKeydown(event) {
        const next = handleMaskBackspaceKeydown(event, formatBrazilianZip);
        if (next !== null) {
            this.zip = next;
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

Alpine.data('phoneFieldMask', (initialValue = '') => ({
    phone: '',

    init() {
        this.phone = formatBrazilianPhone(initialValue ?? '');
    },

    handlePhoneInput(event) {
        this.phone = applyMaskPreservingCursor(event?.target, formatBrazilianPhone, {
            stripBrazilCountryCode: true,
        });
    },

    handlePhoneKeydown(event) {
        const next = handleMaskBackspaceKeydown(event, formatBrazilianPhone, {
            stripBrazilCountryCode: true,
        });
        if (next !== null) {
            this.phone = next;
        }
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
    _releaseSidebarTrap: null,
    _releaseConfirmTrap: null,
    _pageShowHandler: null,

    init() {
        this._pageShowHandler = (event) => {
            if (event.persisted) {
                this.closeAll({ restoreFocus: false });
                resetAllOverlayScrollLocks();
            }
        };
        window.addEventListener('pageshow', this._pageShowHandler);
    },

    destroy() {
        if (this._pageShowHandler) {
            window.removeEventListener('pageshow', this._pageShowHandler);
        }
        this.closeAll({ restoreFocus: false });
    },

    openSidebar() {
        this.sidebarOpen = true;
        this.$nextTick(() => {
            const drawer = document.getElementById('admin-mobile-sidebar');
            if (drawer) {
                this._releaseSidebarTrap = activateOverlayFocusTrap(drawer);
            }
        });
    },

    closeSidebar(options = {}) {
        this.sidebarOpen = false;
        if (this._releaseSidebarTrap) {
            const release = this._releaseSidebarTrap;
            this._releaseSidebarTrap = null;
            release(options);
        }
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

        this.$nextTick(() => {
            const dialog = document.getElementById('admin-confirm-dialog');
            if (dialog) {
                this._releaseConfirmTrap = activateOverlayFocusTrap(dialog);
            }
        });
    },

    cancelConfirm(options = {}) {
        this.confirmOpen = false;
        this._pendingForm = null;
        if (this._releaseConfirmTrap) {
            const release = this._releaseConfirmTrap;
            this._releaseConfirmTrap = null;
            release(options);
        }
    },

    proceedConfirm() {
        const form = this._pendingForm;
        this.cancelConfirm({ restoreFocus: false });

        if (form) {
            form.submit();
        }
    },

    closeAll(options = {}) {
        if (this.confirmOpen) {
            this.cancelConfirm(options);
            return;
        }
        if (this.sidebarOpen) {
            this.closeSidebar(options);
        }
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

/**
 * Carrega GSAP + ScrollTrigger sob demanda (code-splitting) SOMENTE em páginas públicas
 * que possuem elementos `[data-anim]` e quando `prefers-reduced-motion` não está ativo.
 * Páginas transacionais (sacola, checkout, conta, auth) e `/admin` não baixam nem executam GSAP.
 */
function bootEditorialAnimationsWhenNeeded() {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    if (!document.querySelector('[data-anim]')) {
        return;
    }

    import('./animations').then(({ initEditorialAnimations }) => {
        initEditorialAnimations();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootEditorialAnimationsWhenNeeded, { once: true });
} else {
    bootEditorialAnimationsWhenNeeded();
}

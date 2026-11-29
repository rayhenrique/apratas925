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

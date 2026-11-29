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

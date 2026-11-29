import Alpine from 'alpinejs';
import { activateOverlayFocusTrap, resetAllOverlayScrollLocks } from './focus-trap';

/**
 * Bundle JavaScript exclusivo do painel administrativo (`/admin/*`).
 * Isolado de `resources/js/app.js` para garantir que nenhum código de modal de releases,
 * histórico de versões ou estado administrativo seja enviado às páginas públicas da loja.
 */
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
        window.dispatchEvent(new CustomEvent('admin-ui-overlay-opening'));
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

        window.dispatchEvent(new CustomEvent('admin-ui-overlay-opening'));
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
        if (options.fromEscape && document.querySelector('[data-release-modal-open="true"]')) {
            return;
        }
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

Alpine.data('adminReleaseModal', (config = {}) => ({
    open: false,
    submitting: false,
    release: config.initialRelease ?? null,
    missedCount: Number(config.missedCount ?? 0),
    requireAcknowledge: Boolean(config.requireAcknowledge),
    acknowledgeUrl: config.acknowledgeUrl || '',
    _releaseTrap: null,
    _pageShowHandler: null,

    init() {
        if (config.autoOpen && this.release) {
            this.showModal(this.release, {
                missedCount: this.missedCount,
                requireAcknowledge: this.requireAcknowledge,
                restoreFocusOnClose: false,
            });
        }

        this._pageShowHandler = (event) => {
            if (event.persisted && this.open) {
                this.hideModal({ restoreFocus: false });
            }
        };
        window.addEventListener('pageshow', this._pageShowHandler);
    },

    destroy() {
        if (this._pageShowHandler) {
            window.removeEventListener('pageshow', this._pageShowHandler);
        }
        this._releaseFocusTrap({ restoreFocus: false });
    },

    _releaseFocusTrap(options = {}) {
        if (this._releaseTrap) {
            const release = this._releaseTrap;
            this._releaseTrap = null;
            release(options);
        }
    },

    showModal(releaseData, options = {}) {
        if (!releaseData) {
            return;
        }

        window.dispatchEvent(new CustomEvent('admin-release-modal-opening'));
        this.release = releaseData;
        this.missedCount = Number(options.missedCount ?? 0);
        this.requireAcknowledge = Boolean(options.requireAcknowledge ?? false);
        this.open = true;

        this.$nextTick(() => {
            const dialog = this.$refs.releaseDialog;
            if (dialog) {
                this._releaseFocusTrap({ restoreFocus: false });
                this._releaseTrap = activateOverlayFocusTrap(dialog);
            }
        });
    },

    hideModal(options = {}) {
        this.open = false;
        this._releaseFocusTrap(options);
    },

    handleEscape() {
        if (!this.open) {
            return;
        }

        if (this.requireAcknowledge) {
            this.acknowledgeAndClose();
            return;
        }

        this.hideModal({ restoreFocus: true });
    },

    async acknowledgeAndClose() {
        if (!this.open) {
            return;
        }

        if (!this.requireAcknowledge || !this.acknowledgeUrl || !this.release?.version) {
            this.hideModal({ restoreFocus: true });
            return;
        }

        if (this.submitting) {
            return;
        }

        this.submitting = true;
        const versionToAck = this.release.version;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        try {
            await fetch(this.acknowledgeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ version: versionToAck }),
            });
        } catch {
            // Falha de rede ou servidor não bloqueia o fechamento nem o uso do painel administrativo
        } finally {
            this.submitting = false;
            this.requireAcknowledge = false;
            this.hideModal({ restoreFocus: true });
        }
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

window.Alpine = Alpine;
Alpine.start();

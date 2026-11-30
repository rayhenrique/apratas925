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

Alpine.data('productImageBatch', (limits) => ({
    items: [],
    primaryId: null,
    nextId: 0,
    enhanced: false,
    dragging: false,
    error: '',
    status: '',

    init() {
        try {
            const transfer = new DataTransfer();
            const input = this.$refs.fileInput;
            input.files = transfer.files;
            this.enhanced = true;
        } catch {
            // The native multiple-file input remains usable.
        }
    },

    get primaryIndex() {
        return this.primaryId === null ? '' : this.items.findIndex(item => item.id === this.primaryId);
    },

    positionLabel(item, index) {
        const order = 'Foto ' + (index + 1);
        return this.primaryId === item.id ? order + ' · Principal' : order;
    },

    chooseFiles(event) {
        if (this.enhanced) this.add(event.target.files);
    },

    dropFiles(event) {
        this.dragging = false;
        if (this.enhanced) this.add(event.dataTransfer.files);
    },

    add(files) {
        this.error = '';
        const incoming = Array.from(files);
        const accepted = ['image/jpeg', 'image/png', 'image/webp'];
        const totalBytes = this.items.reduce((total, item) => total + item.file.size, 0)
            + incoming.reduce((total, file) => total + file.size, 0);

        if (this.items.length + incoming.length > limits.count) {
            this.error = 'Selecione no máximo ' + limits.count + ' fotos por envio.';
        } else if (incoming.some(file => file.type && !accepted.includes(file.type))) {
            this.error = 'Selecione somente arquivos JPEG, PNG ou WebP.';
        } else if (incoming.some(file => file.size > limits.fileBytes) || totalBytes > limits.totalBytes) {
            this.error = 'As fotos ultrapassam o limite por arquivo ou por envio.';
        } else if (incoming.length > 0) {
            this.items.push(...incoming.map(file => ({
                file,
                id: this.nextId++,
                url: URL.createObjectURL(file),
            })));
            this.status = this.items.length + ' foto(s) na fila de envio.';
        }

        this.sync();
    },

    move(index, offset) {
        const target = index + offset;
        if (target < 0 || target >= this.items.length) return;

        const [item] = this.items.splice(index, 1);
        this.items.splice(target, 0, item);
        this.status = item.file.name + ' movida para a posição ' + (target + 1) + '.';
        this.sync();
    },

    choosePrimary(item) {
        const selected = this.primaryId !== item.id;
        this.primaryId = selected ? item.id : null;
        this.status = selected ? item.file.name + ' será a foto principal.' : 'Seleção de foto principal removida.';
    },

    remove(index) {
        const [item] = this.items.splice(index, 1);
        if (this.primaryId === item.id) this.primaryId = null;
        URL.revokeObjectURL(item.url);
        this.error = '';
        this.status = item.file.name + ' removida.';
        this.sync();
        this.$refs.fileInput.focus();
    },

    sync() {
        const transfer = new DataTransfer();
        this.items.forEach(item => transfer.items.add(item.file));
        this.$refs.fileInput.files = transfer.files;
    },

    destroy() {
        this.items.forEach(item => URL.revokeObjectURL(item.url));
    },
}));

window.Alpine = Alpine;
Alpine.start();

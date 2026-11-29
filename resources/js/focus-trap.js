const FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

let activeLockCount = 0;

function getFocusableElements(container) {
    if (!container) {
        return [];
    }

    return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(
        (el) => el instanceof HTMLElement && (el.offsetParent !== null || el.getClientRects().length > 0),
    );
}

/**
 * Aplica scroll lock, foco inicial, focus trap por teclado (Tab/Shift+Tab)
 * e restauração de foco ao elemento acionador quando o overlay fecha.
 */
export function activateOverlayFocusTrap(container, { initialFocus = null } = {}) {
    if (typeof window === 'undefined' || !container) {
        return () => {};
    }

    const triggerEl = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    activeLockCount += 1;
    document.documentElement.style.overflow = 'hidden';

    let released = false;

    const focusInitial = () => {
        if (released) {
            return;
        }

        const preferred =
            (initialFocus instanceof HTMLElement ? initialFocus : null) ||
            container.querySelector('[data-autofocus]') ||
            getFocusableElements(container)[0];

        if (preferred instanceof HTMLElement) {
            preferred.focus({ preventScroll: true });
        } else {
            if (!container.hasAttribute('tabindex')) {
                container.setAttribute('tabindex', '-1');
            }
            container.focus({ preventScroll: true });
        }
    };

    requestAnimationFrame(() => {
        requestAnimationFrame(focusInitial);
    });

    const onKeyDown = (event) => {
        if (event.key !== 'Tab') {
            return;
        }

        const focusables = getFocusableElements(container);
        if (focusables.length === 0) {
            event.preventDefault();
            return;
        }

        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        const active = document.activeElement;

        if (event.shiftKey) {
            if (active === first || !container.contains(active)) {
                event.preventDefault();
                last.focus();
            }
        } else if (active === last || !container.contains(active)) {
            event.preventDefault();
            first.focus();
        }
    };

    document.addEventListener('keydown', onKeyDown, true);

    return ({ restoreFocus = true } = {}) => {
        if (released) {
            return;
        }
        released = true;

        document.removeEventListener('keydown', onKeyDown, true);
        activeLockCount = Math.max(0, activeLockCount - 1);
        if (activeLockCount === 0) {
            document.documentElement.style.overflow = '';
        }

        if (restoreFocus && triggerEl && document.contains(triggerEl)) {
            requestAnimationFrame(() => {
                triggerEl.focus({ preventScroll: true });
            });
        }
    };
}

export function resetAllOverlayScrollLocks() {
    activeLockCount = 0;
    if (typeof document !== 'undefined') {
        document.documentElement.style.overflow = '';
    }
}

import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

/**
 * Inicializa as animações editoriais da loja A. Pratas 925.
 * Regras obrigatórias (AGENTS.md / LANDING-PAGE-SPEC.md):
 * - Respeita `prefers-reduced-motion: reduce` (nenhuma animação executada).
 * - Anima exclusivamente `opacity` e `transform` (`y`, `scale`).
 * - Sem `pin` e sem scroll-jacking em qualquer viewport.
 * - Sem JS, todo o conteúdo permanece imediatamente visível (progressive enhancement).
 */
export function initEditorialAnimations() {
    if (typeof window === 'undefined') {
        return null;
    }

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion) {
        return null;
    }

    return gsap.context(() => {
        const heroStaggerItems = gsap.utils.toArray('[data-anim="hero-stagger"]');
        if (heroStaggerItems.length > 0) {
            gsap.from(heroStaggerItems, {
                y: 20,
                opacity: 0,
                duration: 0.65,
                stagger: 0.08,
                ease: 'power3.out',
                clearProps: 'transform,opacity',
            });
        }

        const heroMedia = gsap.utils.toArray('[data-anim="hero-media"]');
        if (heroMedia.length > 0) {
            gsap.from(heroMedia, {
                scale: 1.03,
                opacity: 0,
                duration: 0.75,
                ease: 'power2.out',
                clearProps: 'transform,opacity',
            });
        }

        gsap.utils.toArray('[data-anim="reveal-up"]').forEach((element) => {
            gsap.from(element, {
                y: 16,
                opacity: 0,
                duration: 0.55,
                ease: 'power2.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: element,
                    start: 'top 88%',
                    once: true,
                },
            });
        });

        gsap.utils.toArray('[data-anim="reveal-grid"]').forEach((grid) => {
            const items = grid.querySelectorAll('[data-anim-item]');
            if (items.length === 0) {
                return;
            }

            gsap.from(items, {
                y: 16,
                opacity: 0,
                duration: 0.55,
                stagger: 0.06,
                ease: 'power2.out',
                clearProps: 'transform,opacity',
                scrollTrigger: {
                    trigger: grid,
                    start: 'top 88%',
                    once: true,
                },
            });
        });
    });
}

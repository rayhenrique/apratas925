import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

/**
 * Inicializa as animações editoriais da loja A. Pratas 925.
 * Regras obrigatórias (AGENTS.md / LANDING-PAGE-SPEC.md / review-animations):
 * - Respeita `prefers-reduced-motion: reduce` (colapsa movimento e atrasos).
 * - Anima exclusivamente `opacity` e `transform` (`y`, `scale`), sem `pin` nem scroll-jacking.
 * - Coreografia intencional: Lead (título) -> Support (subtítulo/CTAs) -> Decoration (fade-only),
 *   sem atrasar cliques ou bloquear interação.
 * - Sem JS, todo o conteúdo permanece 100% visível (progressive enhancement).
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
        const heroEyebrow = document.querySelector('[data-anim="hero-eyebrow"]');
        const heroLead = document.querySelector('[data-anim="hero-lead"]');
        const heroSupport = gsap.utils.toArray('[data-anim="hero-support"]');
        const heroStaggerItems = gsap.utils.toArray('[data-anim="hero-stagger"]');
        const heroMedia = gsap.utils.toArray('[data-anim="hero-media"]');

        if (heroLead || heroEyebrow || heroSupport.length > 0) {
            const tl = gsap.timeline({ defaults: { ease: 'power3.out', clearProps: 'transform,opacity' } });

            if (heroEyebrow) {
                tl.from(heroEyebrow, { opacity: 0, duration: 0.45 }, 0);
            }

            if (heroLead) {
                tl.from(heroLead, { y: 16, opacity: 0, duration: 0.62 }, 0);
            }

            heroSupport.forEach((el, idx) => {
                const offset = idx === 0 ? 0.07 : 0.13 + (idx - 1) * 0.05;
                tl.from(el, { y: 10, opacity: 0, duration: 0.52 }, offset);
            });

            if (heroMedia.length > 0) {
                tl.from(heroMedia, { scale: 1.025, opacity: 0, duration: 0.7, ease: 'power2.out' }, 0.04);
            }
        } else {
            if (heroStaggerItems.length > 0) {
                gsap.from(heroStaggerItems, {
                    y: 18,
                    opacity: 0,
                    duration: 0.62,
                    stagger: 0.07,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity',
                });
            }

            if (heroMedia.length > 0) {
                gsap.from(heroMedia, {
                    scale: 1.025,
                    opacity: 0,
                    duration: 0.7,
                    ease: 'power2.out',
                    clearProps: 'transform,opacity',
                });
            }
        }

        const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 800;

        gsap.utils.toArray('[data-anim="reveal-up"]').forEach((element) => {
            if (element.getBoundingClientRect().top <= viewportHeight) {
                return;
            }

            ScrollTrigger.create({
                trigger: element,
                start: 'top 92%',
                once: true,
                onEnter: () => {
                    gsap.fromTo(
                        element,
                        { y: 12, opacity: 0.01 },
                        { y: 0, opacity: 1, duration: 0.48, ease: 'power2.out', clearProps: 'transform,opacity' },
                    );
                },
            });
        });

        gsap.utils.toArray('[data-anim="reveal-grid"]').forEach((grid) => {
            const items = grid.querySelectorAll('[data-anim-item]');
            if (items.length === 0 || grid.getBoundingClientRect().top <= viewportHeight) {
                return;
            }

            ScrollTrigger.create({
                trigger: grid,
                start: 'top 92%',
                once: true,
                onEnter: () => {
                    gsap.fromTo(
                        items,
                        { y: 12, opacity: 0.01 },
                        {
                            y: 0,
                            opacity: 1,
                            duration: 0.46,
                            stagger: { amount: Math.min(0.24, items.length * 0.05), ease: 'power1.out' },
                            ease: 'power2.out',
                            clearProps: 'transform,opacity',
                        },
                    );
                },
            });
        });
    });
}

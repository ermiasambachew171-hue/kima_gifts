import { onBeforeUnmount, onMounted, type Ref } from 'vue';
import { router } from '@inertiajs/vue3';
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';

gsap.registerPlugin(ScrollTrigger);

export function useGsapAnimations(scope: Ref<HTMLElement | null>): void {
    let context: gsap.Context | undefined;
    let removeRouterListener: (() => void) | undefined;

    const cleanup = () => {
        context?.revert();
        context = undefined;
    };

    onMounted(() => {
        if (!scope.value || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        context = gsap.context(() => {
            const heroItems = gsap.utils.toArray<HTMLElement>('[data-hero]');
            if (heroItems.length) {
                gsap.from(heroItems, { y: 34, opacity: 0, duration: 0.9, stagger: 0.11, ease: 'power3.out' });
            }

            gsap.utils.toArray<HTMLElement>('[data-reveal]').forEach((element) => {
                gsap.from(element, {
                    y: 30,
                    opacity: 0,
                    duration: 0.75,
                    ease: 'power2.out',
                    scrollTrigger: { trigger: element, start: 'top 88%', once: true },
                });
            });
        }, scope.value);

        removeRouterListener = router.on('before', cleanup);
    });

    onBeforeUnmount(() => {
        removeRouterListener?.();
        cleanup();
    });
}

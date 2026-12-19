<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import GoldenIcon, { type GoldenIconName } from '@/Components/UI/GoldenIcon.vue';

const props = withDefaults(defineProps<{ variant?: 'header' | 'footer' | 'hero'; count?: number }>(), {
    variant: 'header',
    count: 7,
});
const root = ref<HTMLElement | null>(null);
const icons: GoldenIconName[] = ['crown', 'star', 'flower', 'wine', 'ring', 'butterfly', 'gift'];
const layouts = {
    header: [
        { left: 3, top: 12, size: 42 }, { left: 14, top: 62, size: 25 }, { left: 27, top: 4, size: 22 },
        { left: 73, top: 58, size: 27 }, { left: 86, top: 8, size: 40 }, { left: 95, top: 60, size: 30 }, { left: 58, top: 2, size: 20 },
    ],
    footer: [
        { left: 2, top: 8, size: 64 }, { left: 12, top: 72, size: 38 }, { left: 25, top: 18, size: 30 },
        { left: 74, top: 10, size: 42 }, { left: 86, top: 56, size: 68 }, { left: 95, top: 18, size: 36 }, { left: 55, top: 82, size: 32 },
    ],
    hero: [
        { left: 4, top: 18, size: 58 }, { left: 14, top: 72, size: 34 }, { left: 26, top: 8, size: 28 },
        { left: 72, top: 12, size: 34 }, { left: 85, top: 65, size: 62 }, { left: 94, top: 22, size: 40 }, { left: 52, top: 82, size: 26 },
    ],
};
let parent: HTMLElement | null = null;
let frame = 0;
let pointer: PointerEvent | null = null;
let reducedMotion = false;
let touchTimer: number | undefined;

function reset(): void {
    pointer = null;
    if (frame) cancelAnimationFrame(frame);
    frame = 0;
    root.value?.querySelectorAll<HTMLElement>('[data-particle]').forEach((particle) => {
        particle.style.setProperty('--energy', '0');
        particle.style.setProperty('--shift-x', '0px');
        particle.style.setProperty('--shift-y', '0px');
        particle.style.setProperty('--tilt-x', '0deg');
        particle.style.setProperty('--tilt-y', '0deg');
    });
    root.value?.style.setProperty('--pointer-x', '50%');
    root.value?.style.setProperty('--pointer-y', '50%');
}

function renderPointer(): void {
    frame = 0;
    if (!pointer || !root.value) return;
    const bounds = root.value.getBoundingClientRect();
    const x = pointer.clientX - bounds.left;
    const y = pointer.clientY - bounds.top;
    root.value.style.setProperty('--pointer-x', `${x}px`);
    root.value.style.setProperty('--pointer-y', `${y}px`);
    root.value.querySelectorAll<HTMLElement>('[data-particle]').forEach((particle) => {
        const box = particle.getBoundingClientRect();
        const dx = x - (box.left - bounds.left + box.width / 2);
        const dy = y - (box.top - bounds.top + box.height / 2);
        const energy = Math.max(0, 1 - Math.hypot(dx, dy) / 230);
        particle.style.setProperty('--energy', energy.toFixed(3));
        particle.style.setProperty('--shift-x', `${dx * energy * 0.055}px`);
        particle.style.setProperty('--shift-y', `${dy * energy * 0.055}px`);
        particle.style.setProperty('--tilt-x', `${Math.max(-16, Math.min(16, -dy * 0.09))}deg`);
        particle.style.setProperty('--tilt-y', `${Math.max(-16, Math.min(16, dx * 0.09))}deg`);
    });
}

function queueRender(event: PointerEvent): void {
    if (reducedMotion) return;
    pointer = event;
    if (!frame) frame = requestAnimationFrame(renderPointer);
}

function touch(event: PointerEvent): void {
    queueRender(event);
    root.value?.classList.add('golden-ambiance--touched');
    if (touchTimer) window.clearTimeout(touchTimer);
    touchTimer = window.setTimeout(() => root.value?.classList.remove('golden-ambiance--touched'), 450);
}

onMounted(() => {
    parent = root.value?.parentElement ?? null;
    reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!parent || reducedMotion) return;
    parent.addEventListener('pointermove', queueRender, { passive: true });
    parent.addEventListener('pointerdown', touch, { passive: true });
    parent.addEventListener('pointerleave', reset, { passive: true });
    parent.addEventListener('pointercancel', reset, { passive: true });
});

onBeforeUnmount(() => {
    if (parent && !reducedMotion) {
        parent.removeEventListener('pointermove', queueRender);
        parent.removeEventListener('pointerdown', touch);
        parent.removeEventListener('pointerleave', reset);
        parent.removeEventListener('pointercancel', reset);
    }
    if (frame) cancelAnimationFrame(frame);
    if (touchTimer) window.clearTimeout(touchTimer);
});
</script>

<template>
    <div ref="root" class="golden-ambiance" :class="`golden-ambiance--${variant}`" aria-hidden="true">
        <div class="golden-ambiance__aura" />
        <div
            v-for="(icon, index) in icons.slice(0, count)"
            :key="icon"
            data-particle
            class="golden-particle"
            :style="{
                left: `${layouts[variant][index]!.left}%`,
                top: `${layouts[variant][index]!.top}%`,
                width: `${layouts[variant][index]!.size}px`,
                '--delay': `${index * -0.73}s`,
                '--duration': `${5.5 + index * 0.61}s`,
                '--depth': `${0.55 + index * 0.12}`,
                '--energy': '0',
            }"
        >
            <div class="golden-particle__float">
                <div class="golden-particle__tilt">
                    <GoldenIcon :name="icon" />
                    <span class="golden-particle__gleam" />
                </div>
            </div>
        </div>
    </div>
</template>

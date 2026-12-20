<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { t } from '@/Lib/i18n';

const props = withDefaults(defineProps<{ open: boolean; title: string; wide?: boolean }>(), { wide: false });
const emit = defineEmits<{ close: [] }>();
const panel = ref<HTMLElement | null>(null);
const closeButton = ref<HTMLButtonElement | null>(null);
let previouslyFocused: HTMLElement | null = null;
let previousBodyOverflow = '';

function focusableElements(): HTMLElement[] {
    if (!panel.value) return [];
    return [...panel.value.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), video[controls], [tabindex]:not([tabindex="-1"])')]
        .filter((element) => element.getAttribute('aria-hidden') !== 'true' && !element.hidden && getComputedStyle(element).display !== 'none' && getComputedStyle(element).visibility !== 'hidden');
}

function onKeydown(event: KeyboardEvent): void {
    if (!props.open) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        emit('close');
        return;
    }
    if (event.key !== 'Tab') return;

    const focusable = focusableElements();
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (!first || !last) {
        event.preventDefault();
        panel.value?.focus();
        return;
    }
    const active = document.activeElement;
    if (event.shiftKey && (active === first || !panel.value?.contains(active))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (active === last || !panel.value?.contains(active))) {
        event.preventDefault();
        first.focus();
    }
}

watch(() => props.open, async (open) => {
    if (open) {
        previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        await nextTick();
        closeButton.value?.focus();
    } else {
        document.body.style.overflow = previousBodyOverflow;
        await nextTick();
        if (previouslyFocused?.isConnected) previouslyFocused.focus();
        previouslyFocused = null;
    }
}, { flush: 'post' });

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    if (props.open) document.body.style.overflow = previousBodyOverflow;
});
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div v-if="open" class="fixed inset-0 z-[100] flex items-center justify-center p-4 md:p-8" role="dialog" aria-modal="true" :aria-label="t(title)">
                <button type="button" class="absolute inset-0 cursor-default bg-charcoal/70 backdrop-blur-sm" :aria-label="t('Close dialog')" tabindex="-1" aria-hidden="true" @click="emit('close')" />
                <div ref="panel" :class="['relative max-h-[90vh] w-full overflow-y-auto rounded-2xl bg-ivory shadow-2xl outline-none', wide ? 'max-w-5xl' : 'max-w-lg']" tabindex="-1">
                    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-charcoal/10 bg-ivory px-6 py-5">
                        <h2 class="font-display text-2xl text-emerald-dark">{{ t(title) }}</h2>
                        <button ref="closeButton" type="button" class="icon-btn" :aria-label="t('Close')" @click="emit('close')"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button>
                    </div>
                    <div class="p-6 md:p-8"><slot /></div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';

const props = withDefaults(defineProps<{ open: boolean; title: string; wide?: boolean }>(), { wide: false });
const emit = defineEmits<{ close: [] }>();

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && props.open) emit('close');
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div v-if="open" class="fixed inset-0 z-[100] flex items-center justify-center p-4 md:p-8" role="dialog" aria-modal="true" :aria-label="title">
                <button class="absolute inset-0 bg-charcoal/70 backdrop-blur-sm cursor-default" aria-label="Close dialog" @click="emit('close')" />
                <div :class="['relative max-h-[90vh] w-full overflow-y-auto rounded-2xl bg-ivory shadow-2xl', wide ? 'max-w-5xl' : 'max-w-lg']">
                    <div class="sticky top-0 z-10 flex items-center justify-between border-b border-charcoal/10 bg-ivory px-6 py-5">
                        <h2 class="font-display text-2xl text-emerald-dark">{{ title }}</h2>
                        <button class="icon-btn" aria-label="Close" @click="emit('close')"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
                    </div>
                    <div class="p-6 md:p-8"><slot /></div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

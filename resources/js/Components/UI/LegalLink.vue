<script setup lang="ts">
import type { LegalDocumentKey } from '@/Data/legal';

defineOptions({ inheritAttrs: false });
const props = defineProps<{ document: LegalDocumentKey }>();

function open(event: MouseEvent): void {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    window.dispatchEvent(new CustomEvent<LegalDocumentKey>('kima:open-legal', { detail: props.document }));
}
</script>

<template>
    <a :href="document === 'privacy' ? '/privacy' : '/terms'" v-bind="$attrs" @click="open"><slot /></a>
</template>

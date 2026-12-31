<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { previewMode } from '@/Lib/environment';

defineOptions({ inheritAttrs: false });
const props = defineProps<{ href: string }>();
const isExternal = computed(() => {
    if (/^(mailto:|tel:)/i.test(props.href)) return true;
    if (!/^(https?:)?\/\//i.test(props.href)) return false;
    try {
        const base = typeof window === 'undefined' ? 'http://localhost' : window.location.origin;
        return new URL(props.href, base).origin !== new URL(base).origin;
    } catch {
        return true;
    }
});
</script>

<template>
    <component :is="previewMode || isExternal ? 'a' : Link" :href="href" v-bind="$attrs">
        <slot />
    </component>
</template>

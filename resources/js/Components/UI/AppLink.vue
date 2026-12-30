<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { previewMode } from '@/Lib/environment';

defineOptions({ inheritAttrs: false });
defineProps<{ href: string }>();
</script>

<template>
    <component :is="previewMode ? 'a' : Link" :href="href" v-bind="$attrs">
        <slot />
    </component>
</template>

<script setup lang="ts">
import { t } from '@/Lib/i18n';

withDefaults(defineProps<{ eyebrow?: string; title: string; description?: string; align?: 'left' | 'center' }>(), { align: 'center' });
</script>

<template>
    <div :class="['mb-12 md:mb-16', align === 'center' ? 'text-center mx-auto max-w-3xl' : 'max-w-3xl']" data-reveal>
        <p v-if="eyebrow" class="eyebrow" :class="align === 'center' ? 'justify-center' : ''">{{ t(eyebrow) }}</p>
        <h2 class="font-display text-4xl md:text-5xl lg:text-6xl font-medium leading-tight text-emerald-dark mb-5">{{ t(title) }}</h2>
        <p v-if="description" class="text-charcoal/65 text-base md:text-lg leading-relaxed">{{ t(description) }}</p>
    </div>
</template>

<script setup lang="ts">
import { Star } from 'lucide-vue-next';
import { t } from '@/Lib/i18n';

withDefaults(defineProps<{ rating: number; starClass?: string }>(), { starClass: 'h-4 w-4' });
</script>

<template>
    <span class="inline-flex items-center gap-0.5 text-gold" role="img" :aria-label="t('{rating} out of 5 stars', { rating })">
        <Star v-for="star in 5" :key="star" :class="[starClass, star <= Math.round(rating) ? 'text-gold' : 'text-charcoal/15']" :fill="star <= Math.round(rating) ? 'currentColor' : 'none'" :stroke-width="1.5" aria-hidden="true" />
    </span>
</template>

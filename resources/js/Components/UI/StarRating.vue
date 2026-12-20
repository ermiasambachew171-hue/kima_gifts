<script setup lang="ts">
import { t } from '@/Lib/i18n';

defineProps<{ rating: number; reviews?: number; light?: boolean }>();
</script>

<template>
    <div class="flex items-center gap-2" :aria-label="t('{rating} out of 5 stars', { rating })">
        <div class="flex gap-0.5 text-gold" aria-hidden="true">
            <svg v-for="star in 5" :key="star" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8L1.5 7.7l5.9-.9L10 1.5z"/></svg>
        </div>
        <span class="text-sm" :class="light ? 'text-ivory/75' : 'text-charcoal/60'">{{ rating.toFixed(1) }}<template v-if="reviews !== undefined"> ({{ reviews }} {{ t('reviews') }})</template></span>
    </div>
</template>

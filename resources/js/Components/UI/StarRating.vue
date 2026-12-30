<script setup lang="ts">
import RatingStars from '@/Components/UI/RatingStars.vue';
import { t } from '@/Lib/i18n';

defineProps<{ rating: number; reviews?: number; light?: boolean }>();
</script>

<template>
    <div class="flex items-center gap-2">
        <RatingStars :rating="rating" />
        <span class="text-sm" :class="light ? 'text-ivory/75' : 'text-charcoal/60'">{{ rating.toFixed(1) }}<template v-if="reviews !== undefined"> ({{ reviews }} {{ t('reviews') }})</template></span>
    </div>
</template>

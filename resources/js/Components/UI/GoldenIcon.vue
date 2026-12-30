<script setup lang="ts">
import { computed, type Component } from 'vue';
import { PhButterfly, PhCrown, PhDiamond, PhFlower, PhGift, PhStar, PhWine } from '@phosphor-icons/vue';

export type GoldenIconName = 'crown' | 'star' | 'flower' | 'wine' | 'ring' | 'butterfly' | 'gift';

const props = defineProps<{ name: GoldenIconName }>();
const icons: Record<GoldenIconName, Component> = {
    crown: PhCrown,
    star: PhStar,
    flower: PhFlower,
    wine: PhWine,
    ring: PhDiamond,
    butterfly: PhButterfly,
    gift: PhGift,
};
const icon = computed(() => icons[props.name]);
</script>

<template>
    <component :is="icon" class="golden-icon text-gold" weight="duotone" aria-hidden="true" />
</template>

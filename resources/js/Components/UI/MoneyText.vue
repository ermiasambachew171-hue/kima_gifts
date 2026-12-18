<script setup lang="ts">
import { computed } from 'vue';
import { useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';

const props = defineProps<{ etb: number; usd?: number }>();
const { state } = useShop();
const text = computed(() => formatMoney(state.currency === 'USD' ? props.usd ?? props.etb / 55 : props.etb, state.currency));
</script>

<template><span>{{ text }}</span></template>

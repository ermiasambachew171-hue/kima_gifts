<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { computed, nextTick, ref, watch } from 'vue';
import { Search } from 'lucide-vue-next';
import { allProducts as products, productSearchText } from '@/Lib/data';
import { t } from '@/Lib/i18n';
import { useShop } from '@/Stores/useShop';
import AppLink from '@/Components/UI/AppLink.vue';
import AppModal from '@/Components/UI/AppModal.vue';
import type { Product } from '@/Types';

const { state, addItem } = useShop();
function quickAdd(product: Product) {
    if (addItem(product)) state.searchOpen = false;
}
function remainingStock(product: Product): number {
    return Math.max(0, product.stock - state.items
        .filter((item) => item.product.id === product.id)
        .reduce((total, item) => total + item.quantity, 0));
}
const query = ref('');
const input = ref<HTMLInputElement | null>(null);
const results = computed(() => {
    const term = query.value.trim().toLowerCase();
    if (!term) return products().slice(0, 4);
    return products().filter((product) => productSearchText(product).toLowerCase().includes(term)).slice(0, 6);
});
watch(() => state.searchOpen, async (open) => { if (open) { query.value = ''; await nextTick(); input.value?.focus(); } });
</script>

<template><AppModal :open="state.searchOpen" :title="t('Find the perfect gift')" wide @close="state.searchOpen = false"><div class="relative"><Search class="absolute left-4 top-4 h-5 w-5 text-charcoal/40" :stroke-width="1.7" /><input ref="input" v-model="query" class="field pl-12" :placeholder="t('Search roses, cakes, birthdays…')" :aria-label="t('Search products')" /></div><p class="mb-4 mt-6 text-xs font-bold uppercase tracking-widest text-charcoal/45">{{ query ? t('{count} matching gifts', { count: results.length }) : t('Popular right now') }}</p><div v-if="results.length" class="grid gap-3 sm:grid-cols-2"><div v-for="product in results" :key="product.id" class="group relative flex gap-4 rounded-xl border border-charcoal/10 p-3 transition hover:border-gold hover:bg-cream/40"><AppLink :href="`/products/${product.slug}`" class="flex min-w-0 flex-1 gap-4" @click="state.searchOpen = false"><img :src="product.image" :alt="product.name" class="h-20 w-20 rounded-lg object-cover" /><div class="py-1"><p class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ product.category }}</p><h3 class="mt-1 font-display text-lg text-emerald-dark group-hover:text-gold-dark">{{ product.name }}</h3><span class="mt-2 inline-block text-xs font-semibold text-charcoal/55"><IconLabel :text="t('View gift →')" icon="arrow-right" /></span></div></AppLink><button v-if="remainingStock(product) > 0" type="button" class="self-center rounded-full border border-gold px-3 py-1 text-xs font-bold text-gold-dark hover:bg-gold hover:text-emerald-dark" :aria-label="t('Quick add {name}', { name: product.name })" @click="quickAdd(product)"><IconLabel :text="t('+ Add')" icon="plus" /></button></div></div><div v-else class="py-10 text-center"><p class="font-display text-2xl text-emerald-dark">{{ t('No gifts found') }}</p><p class="mt-2 text-sm text-charcoal/55">{{ t('Try “roses”, “cake”, or “birthday”.') }}</p></div></AppModal></template>

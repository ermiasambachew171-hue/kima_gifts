<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { products } from '@/Lib/data';
import { useShop } from '@/Stores/useShop';
import AppLink from '@/Components/UI/AppLink.vue';
import AppModal from '@/Components/UI/AppModal.vue';

const { state } = useShop();
const query = ref('');
const input = ref<HTMLInputElement | null>(null);
const results = computed(() => {
    const term = query.value.trim().toLowerCase();
    if (!term) return products().slice(0, 4);
    return products().filter((product) => `${product.name} ${product.category} ${product.occasions.join(' ')}`.toLowerCase().includes(term)).slice(0, 6);
});
watch(() => state.searchOpen, async (open) => { if (open) { query.value = ''; await nextTick(); input.value?.focus(); } });
</script>

<template><AppModal :open="state.searchOpen" title="Find the perfect gift" wide @close="state.searchOpen = false"><div class="relative"><svg class="absolute left-4 top-4 h-5 w-5 text-charcoal/40" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input ref="input" v-model="query" class="field pl-12" placeholder="Search roses, cakes, birthdays…" aria-label="Search products" /></div><p class="mb-4 mt-6 text-xs font-bold uppercase tracking-widest text-charcoal/45">{{ query ? `${results.length} matching gifts` : 'Popular right now' }}</p><div v-if="results.length" class="grid gap-3 sm:grid-cols-2"><AppLink v-for="product in results" :key="product.id" :href="`/products/${product.slug}`" class="group flex gap-4 rounded-xl border border-charcoal/10 p-3 transition hover:border-gold hover:bg-cream/40" @click="state.searchOpen = false"><img :src="product.image" :alt="product.name" class="h-20 w-20 rounded-lg object-cover" /><div class="py-1"><p class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ product.category }}</p><h3 class="mt-1 font-display text-lg text-emerald-dark group-hover:text-gold-dark">{{ product.name }}</h3><span class="mt-2 inline-block text-xs font-semibold text-charcoal/55">View gift →</span></div></AppLink></div><div v-else class="py-10 text-center"><p class="font-display text-2xl text-emerald-dark">No gifts found</p><p class="mt-2 text-sm text-charcoal/55">Try “roses”, “cake”, or “birthday”.</p></div></AppModal></template>

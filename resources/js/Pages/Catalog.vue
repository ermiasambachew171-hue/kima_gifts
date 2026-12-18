<script setup lang="ts">
import { computed, ref } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import ProductCard from '@/Components/ProductCard.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { categories, products } from '@/Lib/data';

usePageTitle('Shop Thoughtful Gifts');
const params = new URLSearchParams(window.location.search);
const activeCategory = ref(params.get('category') ?? 'all');
const search = ref(params.get('search') ?? '');
const sort = ref('featured');
const maxPrice = ref(3000);
const showFilters = ref(false);
const filtered = computed(() => {
    const term = search.value.toLowerCase().trim();
    const list = products().filter((product) => (activeCategory.value === 'all' || product.categorySlug === activeCategory.value) && (!term || `${product.name} ${product.category} ${product.occasions.join(' ')}`.toLowerCase().includes(term)) && product.priceEtb <= maxPrice.value);
    return [...list].sort((a,b) => sort.value === 'price-low' ? a.priceEtb - b.priceEtb : sort.value === 'price-high' ? b.priceEtb - a.priceEtb : sort.value === 'rating' ? b.rating - a.rating : Number(b.featured) - Number(a.featured));
});
const activeName = computed(() => categories().find((category) => category.slug === activeCategory.value)?.name ?? 'All Thoughtful Gifts');
function reset() { activeCategory.value = 'all'; search.value = ''; maxPrice.value = 3000; sort.value = 'featured'; }
</script>

<template><StoreLayout>
    <section class="page-hero"><div class="absolute inset-0 opacity-20"><img src="/images/red-rose-bouquet.jpg" alt="" class="h-full w-full object-cover" /></div><div class="absolute inset-0 bg-gradient-to-r from-emerald-deep via-emerald-deep/90 to-emerald-deep/50" /><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">The Kima collection</p><h1 class="mt-4 font-display text-5xl md:text-6xl">{{ activeName }}</h1><p class="mx-auto mt-5 max-w-2xl text-sm leading-7 text-ivory/65 sm:text-base">Thoughtfully chosen, beautifully presented, and delivered with care.</p></div></section>
    <section class="section-space bg-ivory"><div class="site-container"><div class="mb-8 flex flex-col gap-4 rounded-2xl border border-charcoal/10 bg-white p-4 sm:flex-row sm:items-center"><div class="relative flex-1"><svg class="absolute left-4 top-3.5 h-5 w-5 text-charcoal/35" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg><input v-model="search" class="field pl-11" placeholder="Search the collection…" aria-label="Search catalog" /></div><button class="btn-outline lg:hidden" @click="showFilters = !showFilters">Filters {{ showFilters ? '−' : '+' }}</button><div class="flex items-center gap-3"><label for="sort" class="text-xs font-semibold text-charcoal/50">Sort by</label><select id="sort" v-model="sort" class="field min-h-11 w-auto py-2"><option value="featured">Featured</option><option value="price-low">Price: low to high</option><option value="price-high">Price: high to low</option><option value="rating">Highest rated</option></select></div></div>
        <div class="grid gap-10 lg:grid-cols-[240px_1fr]"><aside :class="['lg:block', showFilters ? 'block' : 'hidden']"><div class="rounded-2xl border border-charcoal/10 bg-white p-6 lg:sticky lg:top-28"><div class="mb-5 flex items-center justify-between"><h2 class="font-display text-xl text-emerald-dark">Categories</h2><button class="text-xs text-gold-dark underline" @click="reset">Reset</button></div><div class="space-y-1"><button class="filter-link" :class="activeCategory === 'all' ? 'active' : ''" @click="activeCategory = 'all'"><span>All Gifts</span><span>{{ products().length }}</span></button><button v-for="category in categories()" :key="category.id" class="filter-link" :class="activeCategory === category.slug ? 'active' : ''" @click="activeCategory = category.slug"><span>{{ category.name }}</span><span>{{ products().filter(p => p.categorySlug === category.slug).length }}</span></button></div><div class="mt-7 border-t border-charcoal/10 pt-6"><label for="price" class="field-label">Maximum price</label><input id="price" v-model="maxPrice" type="range" min="700" max="3000" step="100" class="w-full accent-[#d4af37]" /><div class="mt-2 flex justify-between text-xs text-charcoal/50"><span>ETB 700</span><span class="font-bold text-emerald-dark">ETB {{ maxPrice.toLocaleString() }}</span></div></div><div class="mt-7 rounded-xl bg-cream/70 p-4"><p class="font-display text-lg text-emerald-dark">Need a little help?</p><p class="mt-2 text-xs leading-5 text-charcoal/55">Tell us about them and we’ll find the perfect gift.</p><AppLink href="/contact" class="mt-3 inline-block text-xs font-bold text-gold-dark underline underline-offset-4">Ask Kima →</AppLink></div></div></aside>
            <div><div class="mb-6 flex items-center justify-between"><p class="text-sm text-charcoal/55"><span class="font-bold text-emerald-dark">{{ filtered.length }}</span> thoughtful gifts</p><button v-if="activeCategory !== 'all' || search" class="text-xs font-semibold text-gold-dark underline" @click="reset">Clear filters</button></div><div v-if="filtered.length" class="grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-6 xl:grid-cols-3"><ProductCard v-for="product in filtered" :key="product.id" :product="product" /></div><div v-else class="rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-20 text-center"><span class="text-4xl">♡</span><h2 class="mt-4 font-display text-3xl text-emerald-dark">No exact match, yet.</h2><p class="mt-3 text-sm text-charcoal/55">Try another search or explore the full collection.</p><button class="btn-forest mt-6" @click="reset">View all gifts</button></div></div>
        </div></div></section>
</StoreLayout></template>

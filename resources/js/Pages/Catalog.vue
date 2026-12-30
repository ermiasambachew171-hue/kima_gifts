<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { Search } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import ProductCard from '@/Components/ProductCard.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { allCategories as categories, allProducts as products, occasionLabel, productSearchText } from '@/Lib/data';
import { t } from '@/Lib/i18n';
import { productPrice } from '@/Lib/pricing';
import { useShop } from '@/Stores/useShop';

usePageTitle('Shop Thoughtful Gifts');
const { state, toggleCurrency } = useShop();
const params = new URLSearchParams(window.location.search);
const defaultMax = () => Math.max(0, ...products().map((product) => productPrice(product, state.currency)));
const numberParam = (name: string, fallback: number): number => {
    const value = Number(params.get(name) ?? fallback);
    return Number.isFinite(value) && value >= 0 ? value : fallback;
};
const activeCategory = ref(params.get('category') ?? 'all');
const activeOccasion = ref(params.get('occasion') ?? 'all');
const search = ref(params.get('search') ?? '');
const sort = ref('featured');
const minPrice = ref(numberParam('min_price', 0));
const maxPrice = ref(numberParam('max_price', defaultMax()));
const showFilters = ref(false);
const occasions = computed(() => [...new Set(products().flatMap((product) => product.occasions))].sort());
const occasionOptions = computed(() => [{ label: 'All occasions', value: 'all' }, ...occasions.value.map((value) => ({ label: occasionLabel(value), value }))]);
const sortOptions = [
    { label: 'Featured', value: 'featured' }, { label: 'Price: low to high', value: 'price-low' },
    { label: 'Price: high to low', value: 'price-high' }, { label: 'Highest rated', value: 'rating' },
];
const invalidRange = computed(() => minPrice.value > maxPrice.value);
const filtered = computed(() => {
    const term = search.value.toLowerCase().trim();
    const list = products().filter((product) => {
        const price = productPrice(product, state.currency);
        return (activeCategory.value === 'all' || product.categorySlug === activeCategory.value)
            && (activeOccasion.value === 'all' || product.occasions.includes(activeOccasion.value))
            && (!term || productSearchText(product).toLowerCase().includes(term))
            && price >= minPrice.value && price <= maxPrice.value;
    });
    return [...list].sort((a, b) => sort.value === 'price-low'
        ? productPrice(a, state.currency) - productPrice(b, state.currency)
        : sort.value === 'price-high'
            ? productPrice(b, state.currency) - productPrice(a, state.currency)
            : sort.value === 'rating'
                ? b.rating - a.rating
                : Number(b.featured) - Number(a.featured));
});
const activeName = computed(() => categories().find((category) => category.slug === activeCategory.value)?.name ?? t('All Thoughtful Gifts'));
const hasFilters = computed(() => activeCategory.value !== 'all' || activeOccasion.value !== 'all' || !!search.value || minPrice.value !== 0 || maxPrice.value !== defaultMax());

watch(() => state.currency, () => {
    minPrice.value = 0;
    maxPrice.value = defaultMax();
});

function reset(): void {
    activeCategory.value = 'all';
    activeOccasion.value = 'all';
    search.value = '';
    minPrice.value = 0;
    maxPrice.value = defaultMax();
    sort.value = 'featured';
}
</script>

<template><StoreLayout>
    <section class="page-hero"><div class="absolute inset-0 opacity-20"><img src="/images/red-rose-bouquet.jpg" alt="" class="h-full w-full object-cover" /></div><div class="absolute inset-0 bg-gradient-to-r from-emerald-deep via-emerald-deep/90 to-emerald-deep/50" /><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">{{ t("The Kima collection") }}</p><h1 class="mt-4 font-display text-5xl md:text-6xl">{{ activeName }}</h1><p class="mx-auto mt-5 max-w-2xl text-sm leading-7 text-ivory/65 sm:text-base">{{ t("Thoughtfully chosen, beautifully presented, and delivered with care.") }}</p></div></section>
    <section class="section-space bg-ivory"><div class="site-container">
        <div class="mb-8 flex flex-col gap-4 rounded-2xl border border-charcoal/10 bg-white p-4 sm:flex-row sm:items-center"><div class="relative flex-1"><Search class="absolute left-4 top-3.5 h-5 w-5 text-charcoal/35" :stroke-width="1.7" aria-hidden="true" /><input v-model="search" class="field pl-11" :placeholder="t('Search the collection…')" :aria-label="t('Search catalog')" /></div><button class="btn-outline lg:hidden" @click="showFilters = !showFilters">{{ t('Filters') }} <IconLabel :icon="showFilters ? 'minus' : 'plus'" /></button><button class="btn-outline shrink-0 text-xs" @click="toggleCurrency">{{ t('Show {currency} prices', { currency: state.currency === 'ETB' ? 'USD' : 'ETB' }) }}</button><div class="flex items-center gap-3"><label for="sort" class="text-xs font-semibold text-charcoal/50">{{ t("Sort by") }}</label><AppSelect id="sort" v-model="sort" :options="sortOptions" :searchable="false" class="w-44" /></div></div>
        <div class="grid gap-10 lg:grid-cols-[250px_1fr]">
            <aside :class="['lg:block', showFilters ? 'block' : 'hidden']"><div class="rounded-2xl border border-charcoal/10 bg-white p-6 lg:sticky lg:top-28"><div class="flex items-center justify-between"><h2 class="font-display text-xl text-emerald-dark">{{ t("Filters") }}</h2><button class="text-xs text-gold-dark underline" @click="reset">{{ t("Reset") }}</button></div>
                <div class="mt-5 space-y-1"><p class="field-label">{{ t("Categories") }}</p><button class="filter-link" :class="activeCategory === 'all' ? 'active' : ''" @click="activeCategory = 'all'"><span>{{ t("All Gifts") }}</span><span>{{ products().length }}</span></button><button v-for="category in categories()" :key="category.id" class="filter-link" :class="activeCategory === category.slug ? 'active' : ''" @click="activeCategory = category.slug"><span>{{ t(category.name) }}</span><span>{{ products().filter((product) => product.categorySlug === category.slug).length }}</span></button></div>
                <div class="mt-6 border-t border-charcoal/10 pt-5"><label for="occasion-filter" class="field-label">{{ t("Occasion") }}</label><AppSelect id="occasion-filter" v-model="activeOccasion" :options="occasionOptions" /></div>
                <fieldset class="mt-6 border-t border-charcoal/10 pt-5"><legend class="field-label">{{ t('Price range ({currency})', { currency: state.currency }) }}</legend><div class="grid grid-cols-2 gap-3"><div><label for="min-price" class="text-[10px] text-charcoal/45">{{ t("Minimum") }}</label><input id="min-price" v-model.number="minPrice" type="number" min="0" class="field mt-1 px-3" /></div><div><label for="max-price" class="text-[10px] text-charcoal/45">{{ t("Maximum") }}</label><input id="max-price" v-model.number="maxPrice" type="number" min="0" class="field mt-1 px-3" /></div></div><p v-if="invalidRange" class="field-error mt-2">{{ t("Minimum price must not exceed maximum price.") }}</p><p class="mt-2 text-[10px] leading-5 text-charcoal/40">{{ t('Filters use each product’s current {currency} price, without currency conversion.', { currency: state.currency }) }}</p></fieldset>
                <div class="mt-7 rounded-xl bg-cream/70 p-4"><p class="font-display text-lg text-emerald-dark">{{ t("Need a little help?") }}</p><p class="mt-2 text-xs leading-5 text-charcoal/55">{{ t("Tell us about them and we’ll find the perfect gift.") }}</p><AppLink href="/contact" class="mt-3 inline-block text-xs font-bold text-gold-dark underline underline-offset-4"><IconLabel :text='t("Ask Kima →")' icon="arrow-right" /></AppLink></div>
            </div></aside>
            <div><div class="mb-6 flex items-center justify-between"><p class="text-sm text-charcoal/55"><span class="font-bold text-emerald-dark">{{ filtered.length }}</span> {{ t("thoughtful gifts") }}</p><button v-if="hasFilters" class="text-xs font-semibold text-gold-dark underline" @click="reset">{{ t("Clear filters") }}</button></div><div v-if="filtered.length" class="grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-6 xl:grid-cols-3"><ProductCard v-for="product in filtered" :key="product.id" :product="product" /></div><div v-else class="rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-20 text-center"><span class="text-4xl"><IconLabel icon="heart" /></span><h2 class="mt-4 font-display text-3xl text-emerald-dark">{{ t("No exact match, yet.") }}</h2><p class="mt-3 text-sm text-charcoal/55">{{ t("Try another occasion, price range, or search.") }}</p><button class="btn-forest mt-6" @click="reset">{{ t("View all gifts") }}</button></div></div>
        </div>
    </div></section>
</StoreLayout></template>

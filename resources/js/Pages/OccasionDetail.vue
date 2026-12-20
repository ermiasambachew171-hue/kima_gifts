<script setup lang="ts">
import { t } from '@/Lib/i18n';
import { computed, ref } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import ProductCard from '@/Components/ProductCard.vue';
import SurpriseConfigurator from '@/Components/SurpriseConfigurator.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { addons, artists, currentOccasion, packages, products } from '@/Lib/data';
import { navigate, queryParams } from '@/Lib/environment';
import { productPrice } from '@/Lib/pricing';
import { useShop } from '@/Stores/useShop';

const occasion = computed(() => currentOccasion());
usePageTitle(computed(() => occasion.value ? t('{occasion} gifts and surprises', { occasion: occasion.value.name }) : 'Occasion not found'));
const { state, selectionCount } = useShop();
const params = queryParams();
const activeCategory = ref(params.get('category') ?? 'all');
const maxPrice = ref(params.get('max_price') ?? '');

function orderedByIds<T extends { id: number }>(items: T[], ids: number[]): T[] {
    return ids.map((id) => items.find((item) => item.id === id)).filter((item): item is T => !!item);
}

const curatedProducts = computed(() => orderedByIds(products(), occasion.value?.productIds ?? []));
const curatedPackages = computed(() => orderedByIds(packages(), occasion.value?.packageIds ?? []));
const curatedAddons = computed(() => orderedByIds(addons(), occasion.value?.addonIds ?? []));
const curatedArtists = computed(() => orderedByIds(artists(), occasion.value?.artistIds ?? []));
const categoryOptions = computed(() => [
    { label: 'All gift categories', value: 'all' },
    ...[...new Map(curatedProducts.value.map((product) => [product.categorySlug, product.category])).entries()]
        .map(([value, label]) => ({ label, value })),
]);
const visibleProducts = computed(() => {
    const budget = Number(maxPrice.value);
    const hasBudget = maxPrice.value !== '' && Number.isFinite(budget) && budget >= 0;
    return curatedProducts.value.filter((product) => (
        (activeCategory.value === 'all' || product.categorySlug === activeCategory.value)
        && (!hasBudget || productPrice(product, state.currency) <= budget)
    ));
});
const hasFilters = computed(() => activeCategory.value !== 'all' || maxPrice.value !== '');

function resetFilters(): void {
    activeCategory.value = 'all';
    maxPrice.value = '';
}

function continueToCheckout(): void {
    navigate('/checkout');
}
</script>

<template><StoreLayout>
    <template v-if="occasion">
        <section class="page-hero"><div class="absolute inset-0 opacity-25"><img :src="occasion.image || '/images/hero-surprise.jpg'" alt="" class="h-full w-full object-cover object-center" /></div><div class="absolute inset-0 bg-gradient-to-b from-emerald-deep/80 to-emerald-deep" /><div class="site-container relative" data-hero><nav class="mb-6 flex items-center justify-center gap-2 text-xs text-ivory/55" :aria-label="t('Breadcrumb')"><AppLink href="/" class="hover:text-gold">{{ t("Home") }}</AppLink><span>/</span><AppLink href="/#occasions" class="hover:text-gold">{{ t("Occasions") }}</AppLink><span>/</span><span class="text-gold">{{ occasion.name }}</span></nav><p class="eyebrow justify-center text-gold">{{ t("Curated occasion collection") }}</p><h1 class="mx-auto mt-5 max-w-4xl font-display text-5xl leading-tight md:text-6xl">{{ t('{occasion} gifts', { occasion: occasion.name }) }}<br /><span class="italic text-gold">{{ t("& surprises.") }}</span></h1><p class="mx-auto mt-6 max-w-2xl text-base leading-8 text-ivory/65">{{ occasion.description }}</p><div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row"><a href="#occasion-gifts" class="btn-gold px-7">{{ t("1. Choose gifts") }}</a><a v-if="curatedPackages.length" href="#occasion-surprise" class="btn-outline border-ivory/30 px-7 text-ivory">{{ t("2. Configure a surprise") }}</a></div></div></section>

        <section id="occasion-gifts" class="section-space scroll-mt-28 bg-ivory"><div class="site-container"><SectionHeader :eyebrow="t('Curated for {occasion}', { occasion: occasion.name })" title="Choose their gift" description="Each gift shows its own price and options. Add now or combine it with a curated surprise below—everything stays in one bag." />
            <div v-if="curatedProducts.length" class="mb-8 grid gap-3 rounded-2xl border border-charcoal/10 bg-white p-4 sm:grid-cols-[minmax(0,1fr)_220px_auto] sm:items-end"><label><span class="field-label">{{ t("Gift category") }}</span><AppSelect v-model="activeCategory" :options="categoryOptions" :searchable="false" :aria-label="t('Filter occasion gifts by category')" /></label><label><span class="field-label">{{ t('Maximum budget ({currency})', { currency: state.currency }) }}</span><input v-model="maxPrice" type="number" min="0" step="1" class="field" :placeholder="t('Any budget')" /></label><button v-if="hasFilters" type="button" class="btn-outline min-h-12" @click="resetFilters">{{ t("Clear filters") }}</button></div>
            <div v-if="visibleProducts.length" class="grid grid-cols-2 gap-x-4 gap-y-10 sm:gap-6 lg:grid-cols-4"><ProductCard v-for="product in visibleProducts" :key="product.id" :product="product" /></div>
            <div v-else-if="curatedProducts.length" class="rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-16 text-center"><h2 class="font-display text-3xl text-emerald-dark">{{ t("No gifts match those filters.") }}</h2><p class="mt-3 text-sm text-charcoal/55">{{ t('Clear the filters to see the full {occasion} collection.', { occasion: occasion.name }) }}</p><button type="button" class="btn-forest mt-6" @click="resetFilters">{{ t("Clear filters") }}</button></div>
            <div v-else class="rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-16 text-center"><h2 class="font-display text-3xl text-emerald-dark">{{ t("Gifts are being curated.") }}</h2><p class="mt-3 text-sm text-charcoal/55">{{ t("You can still explore the complete gift catalog or configure a surprise below.") }}</p><AppLink href="/gifts" class="btn-forest mt-6">{{ t("Browse all gifts") }}</AppLink></div>
        </div></section>

        <section v-if="curatedPackages.length" id="occasion-surprise" class="section-space scroll-mt-28 border-t border-charcoal/10 bg-white"><div class="site-container max-w-6xl"><SectionHeader eyebrow="One shared bag" :title="t('Make the {occasion} moment personal', { occasion: occasion.name })" description="Choose only the packages, add-ons, and artists assigned to this collection. Gifts and services appear together in the same itemized total." /><SurpriseConfigurator :catalog-packages="curatedPackages" :catalog-addons="curatedAddons" :catalog-artists="curatedArtists" :occasion-slug="occasion.slug" :occasion-name="occasion.name" :gift-picker="false" checkout-action @checkout="continueToCheckout" /></div></section>
        <section v-else class="section-space border-t border-charcoal/10 bg-white"><div class="site-container max-w-3xl text-center"><SectionHeader eyebrow="Gift-only collection" title="A simple gift, thoughtfully delivered" description="No surprise packages are curated for this occasion yet. Your gift-only bag and checkout are still ready." /><AppLink href="/surprise-packages" class="btn-outline">{{ t("Browse all surprise packages") }}</AppLink></div></section>

        <section class="bg-gold"><div class="site-container flex flex-col items-center justify-between gap-5 py-8 text-center md:flex-row md:text-left"><div><h2 class="font-display text-3xl text-emerald-deep">{{ t("Everything in one bag.") }}</h2><p class="mt-2 text-sm text-emerald-deep/70">{{ t("Review gifts, package services, add-ons, artist fees, and delivery together.") }}</p></div><button type="button" class="btn-forest shrink-0" @click="state.cartOpen = true">{{ t("Review bag") }}<span v-if="selectionCount"> · {{ selectionCount }}</span></button></div></section>
    </template>
    <section v-else class="page-hero"><div class="site-container relative text-center" data-hero><p class="eyebrow justify-center text-gold">{{ t("Collection unavailable") }}</p><h1 class="mt-5 font-display text-5xl">{{ t("We can’t find that occasion.") }}</h1><p class="mx-auto mt-5 max-w-xl text-ivory/65">{{ t("It may have been unpublished. Explore the current collections or the complete gift catalog.") }}</p><div class="mt-7 flex flex-wrap justify-center gap-3"><AppLink href="/#occasions" class="btn-gold">{{ t("View occasions") }}</AppLink><AppLink href="/gifts" class="btn-outline border-ivory/30 text-ivory">{{ t("Browse gifts") }}</AppLink></div></div></section>
</StoreLayout></template>

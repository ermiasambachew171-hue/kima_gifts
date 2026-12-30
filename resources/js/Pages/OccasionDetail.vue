<script setup lang="ts">
import { computed } from 'vue';
import { t } from '@/Lib/i18n';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import OccasionBundleConfigurator from '@/Components/OccasionBundleConfigurator.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { allPackages, artists, currentOccasion } from '@/Lib/data';
import { navigate } from '@/Lib/environment';
import { useShop } from '@/Stores/useShop';

const occasion = computed(() => currentOccasion());
usePageTitle(computed(() => occasion.value ? t('{occasion} gift bundles and surprises', { occasion: occasion.value.name }) : 'Occasion not found'));
const { state, selectionCount } = useShop();

const curatedBundles = computed(() => {
    const ids = occasion.value?.packageIds ?? [];
    return allPackages().filter((item) => ids.includes(item.id) && item.type === 'gift_bundle');
});
const curatedArtists = computed(() => {
    const ids = occasion.value?.artistIds ?? [];
    return artists().filter((item) => ids.includes(item.id));
});
function continueToCheckout(): void {
    navigate('/checkout');
}
</script>

<template><StoreLayout>
    <template v-if="occasion">
        <section class="relative overflow-hidden bg-forest-deep py-4 text-center text-ivory sm:py-6" data-occasion-hero>
            <div class="absolute inset-0 opacity-20"><img :src="occasion.image || '/images/hero-surprise.jpg'" alt="" class="h-full w-full object-cover object-center" /></div>
            <div class="absolute inset-0 bg-gradient-to-b from-emerald-deep/80 to-emerald-deep" />
            <div class="site-container relative" data-hero>
                <p class="eyebrow hidden justify-center text-[10px] text-gold sm:inline-flex">{{ t("Preconfigured gifts. Your choice of surprise.") }}</p>
                <h1 class="mx-auto mt-2 max-w-5xl font-display text-xl leading-7 sm:text-3xl sm:leading-9 lg:text-4xl lg:leading-10">{{ t('{occasion} gift bundles', { occasion: occasion.name }) }}<span class="hidden italic text-gold sm:ml-2 sm:inline">{{ t("& surprise tiers.") }}</span></h1>
                <p class="mx-auto mt-1 line-clamp-2 max-w-2xl text-xs leading-5 text-ivory/65 sm:mt-2 sm:text-sm sm:leading-6">{{ occasion.description }}</p>
                <div v-if="curatedBundles.length" class="mt-4 flex flex-col justify-center gap-2 sm:flex-row">
                    <a href="#occasion-bundles" class="btn-gold px-5 py-2 text-xs sm:text-sm">{{ t("1. Choose a gift bundle") }}</a>
                    <a href="#occasion-tier" class="btn-outline hidden border-ivory/30 px-5 py-2 text-xs text-ivory sm:inline-flex sm:text-sm">{{ t("4. Choose a surprise tier") }}</a>
                </div>
            </div>
        </section>

        <section class="bg-ivory py-3 sm:py-4"><div class="site-container max-w-7xl">
            <div class="mb-2 flex flex-col items-center justify-center gap-1 text-center sm:mb-4 sm:flex-row sm:gap-3" data-occasion-intro>
                <h2 class="font-display text-xl leading-7 text-emerald-dark sm:text-2xl sm:leading-8">{{ t('Build your occasion order') }}</h2>
                <p class="max-w-2xl text-xs leading-5 text-charcoal/60">{{ t('Choose a bundle, then add extras and a tier.') }}</p>
            </div>
            <OccasionBundleConfigurator v-if="curatedBundles.length" :occasion="occasion" :catalog-packages="curatedBundles" :catalog-artists="curatedArtists" @checkout="continueToCheckout" />
            <div v-else class="rounded-3xl border border-dashed border-charcoal/20 bg-white px-6 py-16 text-center"><h2 class="font-display text-3xl text-emerald-dark">{{ t('Gift bundles are being curated.') }}</h2><p class="mx-auto mt-3 max-w-2xl text-sm leading-6 text-charcoal/55">{{ t('This occasion does not have a preconfigured gift bundle yet. Checkout opens when an administrator assigns a complete bundle; you can still browse the gift catalog.') }}</p><div class="mt-6 flex flex-wrap justify-center gap-3"><AppLink href="/gifts" class="btn-forest">{{ t('Browse all gifts') }}</AppLink><AppLink href="/#occasions" class="btn-outline">{{ t('Explore other occasions') }}</AppLink></div></div>
        </div></section>

        <section class="bg-gold"><div class="site-container flex flex-col items-center justify-between gap-5 py-8 text-center md:flex-row md:text-left"><div><h2 class="font-display text-3xl text-emerald-deep">{{ t('Everything in one bag.') }}</h2><p class="mt-2 text-sm text-emerald-deep/70">{{ t('Review locked bundle gifts, optional extras, the surprise tier, artist fees, and delivery together.') }}</p></div><button type="button" class="btn-forest shrink-0" @click="state.cartOpen = true">{{ t("Review bag") }}<span v-if="selectionCount"> · {{ selectionCount }}</span></button></div></section>
    </template>
    <section v-else class="page-hero"><div class="site-container relative text-center" data-hero><p class="eyebrow justify-center text-gold">{{ t('Collection unavailable') }}</p><h1 class="mt-5 font-display text-5xl">{{ t("We can’t find that occasion.") }}</h1><p class="mx-auto mt-5 max-w-xl text-ivory/65">{{ t("It may have been unpublished. Explore the current collections or the complete gift catalog.") }}</p><div class="mt-7 flex flex-wrap justify-center gap-3"><AppLink href="/#occasions" class="btn-gold">{{ t('View occasions') }}</AppLink><AppLink href="/gifts" class="btn-outline border-ivory/30 text-ivory">{{ t('Browse gifts') }}</AppLink></div></div></section>
</StoreLayout></template>

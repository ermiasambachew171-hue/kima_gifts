<script setup lang="ts">
import { t } from '@/Lib/i18n';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import SurpriseConfigurator from '@/Components/SurpriseConfigurator.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { addons, artists, packages } from '@/Lib/data';
import { navigate } from '@/Lib/environment';
import { applyPackageSelection } from '@/Lib/selection';
import { useShop } from '@/Stores/useShop';

usePageTitle('Surprise Packages');
const { state } = useShop();
const catalog = { packages: packages(), addons: addons(), artists: artists() };
const requestedTier = new URLSearchParams(window.location.search).get('tier');
const requestedPackage = catalog.packages.find((item) => item.tier === requestedTier);
function useGeneralPackage(slug: string | null): void {
    applyPackageSelection(state.config, slug, null, catalog);
}
if (requestedPackage) useGeneralPackage(requestedPackage.slug);
else if (!state.config.packageSlug) {
    useGeneralPackage(catalog.packages.find((item) => item.tier === 'vip')?.slug ?? catalog.packages[0]?.slug ?? null);
}

function continueToCheckout(): void {
    navigate('/checkout');
}
</script>

<template><StoreLayout>
    <section class="page-hero relative overflow-hidden"><div class="absolute inset-0 opacity-20"><img src="/images/ethiopian-artist.jpg" alt="" class="h-full w-full object-cover object-center" /></div><div class="absolute inset-0 bg-gradient-to-br from-emerald-deep via-emerald-deep/95 to-emerald-dark" /><div class="absolute -right-24 -top-24 h-80 w-80 rounded-full border border-gold/15" aria-hidden="true" /><div class="absolute -right-10 -top-10 h-52 w-52 rounded-full border border-gold/10" aria-hidden="true" /><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">{{ t("More than a delivery. A moment.") }}</p><h1 class="mx-auto mt-5 max-w-3xl font-display text-5xl leading-tight md:text-6xl">{{ t("Create a surprise they’ll") }}<br /><span class="italic text-gold">{{ t("never forget.") }}</span></h1><p class="mx-auto mt-6 max-w-2xl text-base leading-8 text-ivory/70">{{ t("Choose your experience, add a personal touch, and let our team coordinate every detail.") }}</p><div class="mx-auto mt-8 h-px w-24 bg-gradient-to-r from-transparent via-gold to-transparent" aria-hidden="true" /></div></section>
    <section class="section-space bg-[#f7f5ef]"><div class="site-container max-w-7xl px-3 sm:px-8 lg:px-10"><SurpriseConfigurator require-package checkout-action @checkout="continueToCheckout" /></div></section>
</StoreLayout></template>

<script setup lang="ts">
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
    <section class="page-hero"><div class="absolute inset-0 opacity-25"><img src="/images/ethiopian-artist.jpg" alt="" class="h-full w-full object-cover object-center" /></div><div class="absolute inset-0 bg-gradient-to-b from-emerald-deep/80 to-emerald-deep" /><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">More than a delivery. A moment.</p><h1 class="mx-auto mt-5 max-w-3xl font-display text-5xl leading-tight md:text-6xl">Create a surprise they’ll<br /><span class="italic text-gold">never forget.</span></h1><p class="mx-auto mt-6 max-w-2xl text-base leading-8 text-ivory/65">Choose your experience, add a personal touch, and let our team coordinate every detail.</p></div></section>
    <section class="section-space bg-ivory"><div class="site-container max-w-6xl"><SurpriseConfigurator require-package checkout-action @checkout="continueToCheckout" /></div></section>
</StoreLayout></template>

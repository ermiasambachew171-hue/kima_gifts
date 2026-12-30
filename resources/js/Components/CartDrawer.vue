<script setup lang="ts">
import { computed } from 'vue';
import { ArrowRight, Minus, Plus, ShoppingBag, Trash2, X } from 'lucide-vue-next';
import { useShop } from '@/Stores/useShop';
import { allOccasionCollections, allPackages, artists, artistServiceLabel, artistServiceSelection, localizedProduct } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { serverMessage } from '@/Lib/serverMessages';
import { t } from '@/Lib/i18n';
import { formatMoney } from '@/Lib/pricing';
import { occasionExtrasError, selectionConfigurationError, tierRequiresArtist } from '@/Lib/selection';
import AppLink from '@/Components/UI/AppLink.vue';
import ClearBagButton from '@/Components/UI/ClearBagButton.vue';
import type { CartItem } from '@/Types';

const {
    state, selectionCount, subtotal, packageFee, serviceFee, artistFee,
    bundleDeliveryFee, serviceDeliveryFee, total,
    updateQuantity, removeItem, removePackage, removeArtist, unitPrice,
} = useShop();
const selectedPackage = computed(() => allPackages().find((item) => item.slug === state.config.packageSlug && item.type === 'gift_bundle'));
const selectedServicePackage = computed(() => allPackages().find((item) => item.slug === state.config.servicePackageSlug && item.type === 'service_tier'));
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId));
const selectedServiceOffer = computed(() => selectedArtist.value
    ? artistServiceSelection(selectedArtist.value, state.config.artistServiceId, state.config.artistService)
    : undefined);
const serviceRequiresArtist = computed(() => tierRequiresArtist(selectedServicePackage.value));
const selectedOccasion = computed(() => allOccasionCollections().find((occasion) => occasion.slug === state.config.occasionSlug));
const reviewHref = computed(() => selectedOccasion.value ? `/occasions/${selectedOccasion.value.slug}` : '/#occasions');
const hasSelection = computed(() => selectionCount.value > 0);
const displayItems = computed(() => state.items.map((item) => ({ ...item, product: localizedProduct(item.product) })));
const configurationError = computed(() => selectionConfigurationError(
    state.config, selectedPackage.value, selectedArtist.value, t, selectedServicePackage.value, selectedOccasion.value,
) ?? occasionExtrasError(state.items, selectedPackage.value, selectedOccasion.value, t));

function removeServiceTier(): void {
    state.config.servicePackageSlug = null;
    state.config.artistId = null;
    state.config.artistServiceId = null;
    state.config.artistService = null;
}
function maximumQuantity(item: CartItem): number {
    const otherConfigurations = state.items
        .filter((entry) => entry.product.id === item.product.id && entry.key !== item.key)
        .reduce((total, entry) => total + entry.quantity, 0);
    return Math.max(0, Math.floor(item.product.stock) - otherConfigurations);
}
function itemOptions(item: CartItem): string[] {
    return item.product.attributes.flatMap((attribute) => {
        const option = attribute.options.find((candidate) => candidate.id === Number(item.selectedOptions[attribute.id]));
        return option ? [`${attribute.name}: ${option.label}`] : [];
    });
}
</script>

<template>
    <Teleport to="body"><Transition name="fade"><div v-if="state.cartOpen" class="fixed inset-0 z-[90]">
        <button class="absolute inset-0 bg-charcoal/60 backdrop-blur-sm" :aria-label="t('Close shopping bag')" @click="state.cartOpen = false" />
        <Transition name="slide-left" appear><aside class="absolute bottom-0 right-0 top-0 flex w-full max-w-md flex-col bg-ivory shadow-2xl" :aria-label="t('Shopping bag')">
            <div class="flex items-center justify-between border-b border-charcoal/10 px-6 py-5"><div><h2 class="font-display text-2xl text-emerald-dark">{{ t('Your Bag') }}</h2><p class="mt-1 text-xs text-charcoal/50">{{ selectionCount }} {{ t(selectionCount === 1 ? 'item' : 'items') }} · {{ t('occasion gifts and services') }}</p></div><button class="icon-btn" :aria-label="t('Close')" @click="state.cartOpen = false"><X class="h-5 w-5" :stroke-width="1.8" /></button></div>

            <div v-if="!hasSelection" class="flex flex-1 flex-col items-center justify-center px-8 text-center"><span class="mb-5 flex h-20 w-20 items-center justify-center rounded-full bg-cream text-gold-dark"><ShoppingBag class="h-9 w-9" :stroke-width="1.4" /></span><h3 class="font-display text-2xl text-emerald-dark">{{ t('Your bag is waiting') }}</h3><p class="mt-3 text-sm leading-6 text-charcoal/55">{{ t('Choose an occasion, a preconfigured gift bundle, and a separate service tier. Optional gift extras can be added after the bundle.') }}</p><div class="mt-6 flex flex-wrap justify-center gap-3"><AppLink href="/products" class="btn-forest" @click="state.cartOpen = false">{{ t('Explore gifts') }}</AppLink><AppLink href="/#occasions" class="btn-outline" @click="state.cartOpen = false">{{ t('Choose an occasion') }}</AppLink></div></div>

            <div v-else class="flex-1 space-y-5 overflow-y-auto px-6 py-6">
                <section v-if="state.items.length" aria-labelledby="bag-gifts-heading"><h3 id="bag-gifts-heading" class="mb-3 text-[10px] font-bold uppercase tracking-[.16em] text-charcoal/45">{{ t('Gifts') }}</h3><div v-for="item in displayItems" :key="item.key" class="flex gap-4 border-b border-charcoal/10 pb-5"><img :src="item.product.image" :alt="item.product.name" class="h-24 w-20 rounded-lg object-cover" /><div class="min-w-0 flex-1"><div class="flex justify-between gap-2"><h3 class="font-display text-lg leading-tight text-emerald-dark">{{ item.product.name }}</h3><button v-if="!item.packageSlug && !item.locked" type="button" class="text-charcoal/35 transition hover:text-red-600" :aria-label="t('Remove {name}', { name: item.product.name })" @click="removeItem(item.key)"><Trash2 class="h-4 w-4" /></button></div><p class="mt-1 text-xs text-charcoal/50">{{ item.product.category }}</p><p v-if="item.locked" class="mt-1 text-[10px] font-bold text-gold-dark">{{ t('Locked in bundle') }} · {{ t('quantity {count}', { count: item.quantity }) }}</p><p v-else class="mt-1 text-[10px] font-bold text-charcoal/45">{{ state.config.checkoutMode === 'occasion_bundle' ? t('Optional occasion extra') : t('Gift draft · occasion bundle required at checkout') }}</p>
                    <ul v-if="itemOptions(item).length" class="mt-1.5 space-y-0.5 text-[10px] leading-4 text-gold-dark" data-cart-option-summary><li v-for="option in itemOptions(item)" :key="option">{{ option }}</li></ul>
                    <div v-if="!item.locked && !item.packageSlug" class="mt-3 flex items-center justify-between gap-2"><div class="flex items-center rounded-full border border-charcoal/15"><button type="button" class="px-3 py-1 disabled:cursor-not-allowed disabled:opacity-40" :disabled="item.quantity <= 1" :aria-label="t('Decrease {name} quantity', { name: item.product.name })" @click="updateQuantity(item.key, item.quantity - 1)"><Minus class="h-3.5 w-3.5" /></button><span class="w-6 text-center text-xs font-bold">{{ item.quantity }}</span><button type="button" class="px-3 py-1 disabled:cursor-not-allowed disabled:opacity-40" :disabled="item.quantity >= maximumQuantity(item)" :aria-label="t('Increase {name} quantity', { name: item.product.name })" @click="updateQuantity(item.key, item.quantity + 1)"><Plus class="h-3.5 w-3.5" /></button></div><span class="text-sm font-bold text-emerald-dark">{{ formatMoney(unitPrice(item) * item.quantity, state.currency) }}</span></div><div v-else class="mt-3 flex items-center justify-between gap-2 text-[10px] font-bold text-charcoal/45"><span>{{ t('Read-only preset') }}</span><span class="text-sm font-bold text-emerald-dark">{{ formatMoney(unitPrice(item) * item.quantity, state.currency) }}</span></div>
                </div></div></section>

                <section v-if="state.config.packageSlug" class="rounded-xl border border-gold/25 bg-gold/5 p-4" aria-labelledby="bag-package-heading"><div class="flex items-start justify-between gap-3"><div class="min-w-0 flex-1"><p id="bag-package-heading" class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t('Gift bundle') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedPackage?.name ?? t('Bundle unavailable') }}</h3><p v-if="selectedOccasion" class="mt-1 text-[10px] font-bold text-gold-dark">{{ selectedOccasion.name }} {{ t('occasion') }}</p></div><span class="text-sm font-bold text-emerald-dark">{{ formatMoney(packageFee, state.currency) }}</span></div><div class="mt-3 flex items-center justify-between gap-3 border-t border-gold/15 pt-2"><p class="text-[10px] leading-4 text-charcoal/45">{{ t('Removing it also removes the dependent tier and artist.') }}</p><button type="button" class="shrink-0 text-xs font-bold text-red-700 underline underline-offset-4" @click="removePackage">{{ t('Remove bundle') }}</button></div></section>

                <section v-if="state.config.servicePackageSlug" class="rounded-xl border border-gold/25 bg-gold/5 p-4" aria-labelledby="bag-service-heading"><div class="flex items-start justify-between gap-3"><div><p id="bag-service-heading" class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t('Surprise service tier') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedServicePackage?.name ?? t('Tier unavailable') }}</h3><p class="mt-1 text-[10px] text-charcoal/45">{{ serviceRequiresArtist ? t('Listed services included · required artist fee separate') : t('Standard is delivery-person-only · no artist fee') }}</p></div><span class="shrink-0 text-sm font-bold text-emerald-dark">{{ formatMoney(serviceFee, state.currency) }}</span></div><button type="button" class="mt-3 text-xs font-bold text-red-700 underline underline-offset-4" @click="removeServiceTier">{{ t('Remove service tier') }}</button></section>

                <section v-if="selectedArtist && serviceRequiresArtist" class="rounded-xl border border-charcoal/10 bg-white p-4" aria-labelledby="bag-artist-heading"><div class="flex items-start justify-between gap-3"><div><p id="bag-artist-heading" class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t('Assigned occasion artist') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedArtist.name }}</h3><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ selectedServiceOffer ? artistServiceLabel(selectedArtist, selectedServiceOffer.name) : t('Service required') }}</p></div><span class="shrink-0 text-sm font-bold text-emerald-dark">{{ formatMoney(artistFee, state.currency) }}</span></div><button type="button" class="mt-3 text-xs font-bold text-red-700 underline underline-offset-4" @click="removeArtist">{{ t('Remove artist') }}</button></section>
            </div>

            <div v-if="hasSelection" class="border-t border-charcoal/10 bg-white p-6"><p v-if="state.mutationError" class="mb-3 rounded-lg bg-red-50 p-3 text-xs leading-5 text-red-700" role="alert">{{ serverMessage(state.mutationError) }}</p><p v-if="configurationError" class="mb-4 rounded-lg bg-red-50 p-3 text-xs leading-5 text-red-700" role="alert">{{ t(configurationError) }}</p><dl class="space-y-2 text-xs text-charcoal/60"><div class="flex justify-between gap-3"><dt>{{ t('Gifts and extras') }}</dt><dd>{{ formatMoney(subtotal, state.currency) }}</dd></div><div v-if="selectedPackage" class="flex justify-between gap-3"><dt>{{ t('Gift bundle') }}</dt><dd>{{ formatMoney(packageFee, state.currency) }}</dd></div><div v-if="selectedServicePackage" class="flex justify-between gap-3"><dt>{{ t('Service tier') }}</dt><dd>{{ formatMoney(serviceFee, state.currency) }}</dd></div><div v-if="selectedArtist && serviceRequiresArtist" class="flex justify-between gap-3"><dt>{{ t('Artist') }}</dt><dd>{{ formatMoney(artistFee, state.currency) }}</dd></div><div class="flex justify-between gap-3"><dt>{{ t('Bundle delivery') }}</dt><dd>{{ formatMoney(bundleDeliveryFee, state.currency) }}</dd></div><div class="flex justify-between gap-3"><dt>{{ t('Tier delivery / equipment') }}</dt><dd>{{ formatMoney(serviceDeliveryFee, state.currency) }}</dd></div><div class="flex items-end justify-between gap-3 border-t border-charcoal/10 pt-3 text-sm font-bold text-emerald-dark"><dt>{{ t('Current selection total') }}</dt><dd class="font-display text-xl">{{ formatMoney(total, state.currency) }}</dd></div></dl><p class="mb-4 mt-2 text-[10px] leading-4 text-charcoal/45">{{ previewMode ? t('Preview estimate · no real charge.') : t('Estimated until the authoritative server quote.') }} {{ t('Checkout requires an active occasion, gift bundle, and service tier.') }}</p><ClearBagButton class="mb-4" /><AppLink :href="configurationError ? reviewHref : '/checkout'" class="btn-gold w-full" @click="state.cartOpen = false">{{ configurationError ? t('Review occasion selection') : t('Continue to Checkout') }} <ArrowRight class="h-4 w-4" aria-hidden="true" /></AppLink><button type="button" class="mt-4 w-full text-center text-xs font-semibold text-charcoal/50 underline underline-offset-4" @click="state.cartOpen = false">{{ t('Keep shopping') }}</button></div>
        </aside></Transition>
    </div></Transition></Teleport>
</template>

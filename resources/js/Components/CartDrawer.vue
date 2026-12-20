<script setup lang="ts">
import { computed } from 'vue';
import { useShop } from '@/Stores/useShop';
import { addons, artists, artistServiceLabel, localizedProduct, occasionCollections, packages } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { t } from '@/Lib/i18n';
import { formatMoney } from '@/Lib/pricing';
import { selectionConfigurationError } from '@/Lib/selection';
import AppLink from '@/Components/UI/AppLink.vue';
import ClearBagButton from '@/Components/UI/ClearBagButton.vue';
import type { CartItem } from '@/Types';

const {
    state, selectionCount, subtotal, packageFee, artistFee, addonsFee, deliveryFee, total,
    updateQuantity, removeItem, removePackage, removeArtist, removeAddon, unitPrice,
} = useShop();
const selectedPackage = computed(() => packages().find((item) => item.slug === state.config.packageSlug));
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId));
const selectedAddons = computed(() => addons().filter((item) => state.config.addonIds.includes(item.id)));
const selectedOccasion = computed(() => occasionCollections().find((occasion) => occasion.slug === state.config.occasionSlug));
const reviewHref = computed(() => selectedOccasion.value ? `/occasions/${selectedOccasion.value.slug}` : '/surprise-packages');
const hasSelection = computed(() => selectionCount.value > 0);
const displayItems = computed(() => state.items.map((item) => ({ ...item, product: localizedProduct(item.product) })));
const configurationError = computed(() => selectionConfigurationError(state.config, selectedPackage.value, selectedArtist.value, selectedAddons.value, t));

function maximumQuantity(item: CartItem): number {
    const otherConfigurations = state.items
        .filter((entry) => entry.product.id === item.product.id && entry.key !== item.key)
        .reduce((total, entry) => total + entry.quantity, 0);
    return Math.max(0, Math.floor(item.product.stock) - otherConfigurations);
}
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div v-if="state.cartOpen" class="fixed inset-0 z-[90]">
                <button class="absolute inset-0 bg-charcoal/60 backdrop-blur-sm" :aria-label="t('Close shopping bag')" @click="state.cartOpen = false" />
                <Transition name="slide-left" appear>
                    <aside class="absolute bottom-0 right-0 top-0 flex w-full max-w-md flex-col bg-ivory shadow-2xl" :aria-label="t('Shopping bag')">
                        <div class="flex items-center justify-between border-b border-charcoal/10 px-6 py-5">
                            <div><h2 class="font-display text-2xl text-emerald-dark">{{ t('Your Bag') }}</h2><p class="mt-1 text-xs text-charcoal/50">{{ selectionCount }} {{ t(selectionCount === 1 ? 'item' : 'items') }} · {{ t('gifts and services together') }}</p></div>
                            <button class="icon-btn" :aria-label="t('Close')" @click="state.cartOpen = false"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path d="m6 6 12 12M18 6 6 18" /></svg></button>
                        </div>

                        <div v-if="!hasSelection" class="flex flex-1 flex-col items-center justify-center px-8 text-center">
                            <span class="mb-5 flex h-20 w-20 items-center justify-center rounded-full bg-cream text-gold-dark"><svg class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.4"><path d="M5 8h14l-1 13H6L5 8Z" /><path d="M9 9V6a3 3 0 0 1 6 0v3" /></svg></span>
                            <h3 class="font-display text-2xl text-emerald-dark">{{ t('Your bag is waiting') }}</h3>
                            <p class="mt-3 text-sm leading-6 text-charcoal/55">{{ t('Choose a gift or configure a surprise. Everything will appear in this same bag.') }}</p>
                            <div class="mt-6 flex flex-wrap justify-center gap-3"><AppLink href="/products" class="btn-forest" @click="state.cartOpen = false">{{ t('Explore gifts') }}</AppLink><AppLink href="/surprise-packages" class="btn-outline" @click="state.cartOpen = false">{{ t('Plan a surprise') }}</AppLink></div>
                        </div>

                        <div v-else class="flex-1 space-y-5 overflow-y-auto px-6 py-6">
                            <section v-if="state.items.length" aria-labelledby="bag-gifts-heading">
                                <h3 id="bag-gifts-heading" class="mb-3 text-[10px] font-bold uppercase tracking-[.16em] text-charcoal/45">{{ t('Gifts') }}</h3>
                                <div v-for="item in displayItems" :key="item.key" class="flex gap-4 border-b border-charcoal/10 pb-5">
                                    <img :src="item.product.image" :alt="item.product.name" class="h-24 w-20 rounded-lg object-cover" />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex justify-between gap-2"><h3 class="font-display text-lg leading-tight text-emerald-dark">{{ item.product.name }}</h3><button type="button" class="text-xl leading-none text-charcoal/35 hover:text-red-600" :aria-label="t('Remove {name}', { name: item.product.name })" @click="removeItem(item.key)">×</button></div>
                                        <p class="mt-1 text-xs text-charcoal/50">{{ item.product.category }}</p>
                                        <div class="mt-3 flex items-center justify-between gap-2"><div class="flex items-center rounded-full border border-charcoal/15"><button type="button" class="px-3 py-1" :aria-label="t('Decrease {name} quantity', { name: item.product.name })" @click="updateQuantity(item.key, item.quantity - 1)">−</button><span class="w-6 text-center text-xs font-bold">{{ item.quantity }}</span><button type="button" class="px-3 py-1 disabled:cursor-not-allowed disabled:opacity-40" :disabled="item.quantity >= maximumQuantity(item)" :aria-label="item.quantity >= maximumQuantity(item) ? t('{name} maximum stock reached', { name: item.product.name }) : t('Increase {name} quantity', { name: item.product.name })" @click="updateQuantity(item.key, item.quantity + 1)">+</button></div><span class="text-sm font-bold text-emerald-dark">{{ formatMoney(unitPrice(item) * item.quantity, state.currency) }}</span></div>
                                    </div>
                                </div>
                            </section>

                            <section v-if="selectedPackage" class="rounded-xl border border-gold/25 bg-gold/5 p-4" aria-labelledby="bag-package-heading">
                                <div class="flex items-start justify-between gap-3"><div class="min-w-0 flex-1"><p id="bag-package-heading" class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t(selectedPackage.tier) }} {{ t('package') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedPackage.name }}</h3><p v-if="selectedOccasion" class="mt-1 text-[10px] font-bold text-gold-dark">{{ selectedOccasion.name }} {{ t('collection') }}</p></div><span class="text-sm font-bold text-emerald-dark">{{ formatMoney(packageFee, state.currency) }}</span></div>
                                <div class="mt-3 flex items-center justify-between gap-3 border-t border-gold/15 pt-2"><p class="text-[10px] leading-4 text-charcoal/45">{{ t('Removing it also removes dependent artist and add-ons.') }}</p><button type="button" class="shrink-0 text-xs font-bold text-red-700 underline underline-offset-4" :aria-label="t('Remove package and dependent artist and add-ons')" @click="removePackage">{{ t('Remove package') }}</button></div>
                            </section>

                            <section v-if="selectedArtist" class="rounded-xl border border-charcoal/10 bg-white p-4" aria-labelledby="bag-artist-heading">
                                <div class="flex items-start justify-between gap-3"><div><p id="bag-artist-heading" class="text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t('Artist') }}</p><h3 class="mt-1 text-sm font-bold text-emerald-dark">{{ selectedArtist.name }}</h3><p class="mt-1 text-xs leading-5 text-charcoal/50">{{ state.config.artistService ? artistServiceLabel(selectedArtist, state.config.artistService) : t('Service to be confirmed') }}</p></div><span class="shrink-0 text-sm font-bold text-emerald-dark">{{ formatMoney(artistFee, state.currency) }}</span></div>
                                <button type="button" class="mt-3 text-xs font-bold text-red-700 underline underline-offset-4" :aria-label="t('Remove {name}', { name: selectedArtist.name })" @click="removeArtist">{{ t('Remove artist') }}</button>
                            </section>

                            <section v-if="selectedAddons.length" aria-labelledby="bag-addons-heading">
                                <h3 id="bag-addons-heading" class="mb-2 text-[10px] font-bold uppercase tracking-[.16em] text-charcoal/45">{{ t('Optional add-ons') }}</h3>
                                <div v-for="addon in selectedAddons" :key="addon.id" class="mb-2 flex items-start justify-between gap-3 rounded-lg border border-charcoal/10 bg-white p-3"><div><p class="text-xs font-bold text-emerald-dark">{{ addon.name }}</p><p class="mt-1 text-xs font-semibold text-gold-dark">+ {{ formatMoney(state.currency === 'USD' ? addon.priceUsd : addon.priceEtb, state.currency) }}</p></div><button type="button" class="shrink-0 text-xs font-bold text-red-700 underline underline-offset-4" :aria-label="t('Remove {name}', { name: addon.name })" @click="removeAddon(addon.id)">{{ t('Remove') }}</button></div>
                            </section>
                        </div>

                        <div v-if="hasSelection" class="border-t border-charcoal/10 bg-white p-6">
                            <p v-if="configurationError" class="mb-4 rounded-lg bg-red-50 p-3 text-xs leading-5 text-red-700" role="alert">{{ t(configurationError) }}</p>
                            <dl class="space-y-2 text-xs text-charcoal/60"><div class="flex justify-between gap-3"><dt>{{ t('Gifts') }}</dt><dd>{{ formatMoney(subtotal, state.currency) }}</dd></div><div v-if="selectedPackage" class="flex justify-between gap-3"><dt>{{ t('Package') }}</dt><dd>{{ formatMoney(packageFee, state.currency) }}</dd></div><div v-if="selectedArtist" class="flex justify-between gap-3"><dt>{{ t('Artist') }}</dt><dd>{{ formatMoney(artistFee, state.currency) }}</dd></div><div v-if="selectedAddons.length" class="flex justify-between gap-3"><dt>{{ t('Add-ons') }}</dt><dd>{{ formatMoney(addonsFee, state.currency) }}</dd></div><div class="flex justify-between gap-3"><dt>{{ t('Delivery') }}</dt><dd>{{ formatMoney(deliveryFee, state.currency) }}</dd></div><div class="flex items-end justify-between gap-3 border-t border-charcoal/10 pt-3 text-sm font-bold text-emerald-dark"><dt>{{ t('Current selection total') }}</dt><dd class="font-display text-xl">{{ formatMoney(total, state.currency) }}</dd></div></dl>
                            <p class="mb-4 mt-2 text-[10px] leading-4 text-charcoal/45">{{ previewMode ? t('Preview estimate · no real charge.') : t('Estimated until the server quote at checkout.') }} {{ t('Includes every selected gift and service.') }}</p>
                            <ClearBagButton class="mb-4" />
                            <AppLink :href="configurationError ? reviewHref : '/checkout'" class="btn-gold w-full" @click="state.cartOpen = false">{{ configurationError ? t('Review selection') : t('Continue to Checkout') }} <span>→</span></AppLink>
                            <button type="button" class="mt-4 w-full text-center text-xs font-semibold text-charcoal/50 underline underline-offset-4" @click="state.cartOpen = false">{{ t('Keep shopping') }}</button>
                        </div>
                    </aside>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>

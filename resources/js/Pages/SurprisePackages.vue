<script setup lang="ts">
import { computed, ref } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { addons, artists, packages } from '@/Lib/data';
import { useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';
import { navigate } from '@/Lib/environment';
import type { SurpriseTier } from '@/Types';

usePageTitle('Surprise Packages');
const { state, packageFee, artistFee, addonsFee } = useShop();
const selectedTier = ref<SurpriseTier>((packages().find((item) => item.slug === state.config.packageSlug)?.tier ?? 'vip'));
const selectedPackage = computed(() => packages().find((item) => item.tier === selectedTier.value)!);
const availableAddons = computed(() => addons().filter((addon) => addon.applicableTiers.includes(selectedTier.value)));
const availableArtists = computed(() => artists().filter((artist) => artist.available));
const error = ref('');
const minDate = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
const configTotal = computed(() => packageFee.value + artistFee.value + addonsFee.value);

function selectPackage(tier: SurpriseTier) {
    selectedTier.value = tier;
    state.config.packageSlug = packages().find((item) => item.tier === tier)?.slug ?? null;
    state.config.addonIds = state.config.addonIds.filter((id) => availableAddons.value.some((addon) => addon.id === id));
    if (!selectedPackage.value.requiresArtist) state.config.artistId = null;
    error.value = '';
}
selectPackage(selectedTier.value);

function toggleAddon(id: number) {
    state.config.addonIds = state.config.addonIds.includes(id) ? state.config.addonIds.filter((item) => item !== id) : [...state.config.addonIds, id];
}
function continueToCheckout() {
    if (!state.config.packageSlug) { error.value = 'Please choose a surprise package.'; return; }
    if (selectedPackage.value.requiresArtist && !state.config.artistId) { error.value = 'Please choose an artist for your surprise.'; return; }
    if (!state.config.deliveryDate) { error.value = 'Please choose your preferred surprise date.'; return; }
    error.value = '';
    navigate('/checkout');
}
</script>

<template><StoreLayout>
    <section class="page-hero"><div class="absolute inset-0 opacity-25"><img src="/images/ethiopian-artist.jpg" alt="" class="h-full w-full object-cover object-center" /></div><div class="absolute inset-0 bg-gradient-to-b from-emerald-deep/80 to-emerald-deep" /><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">More than a delivery. A moment.</p><h1 class="mx-auto mt-5 max-w-3xl font-display text-5xl leading-tight md:text-6xl">Create a surprise they’ll<br /><span class="italic text-gold">never forget.</span></h1><p class="mx-auto mt-6 max-w-2xl text-base leading-8 text-ivory/65">Choose your experience, add a personal touch, and let our team coordinate every detail.</p></div></section>
    <section class="section-space bg-ivory"><div class="site-container"><SectionHeader eyebrow="Choose your experience" title="Three ways to make it unforgettable" description="Every package includes careful coordination, premium presentation, and delivery updates." /><div class="grid gap-6 lg:grid-cols-3"><button v-for="item in packages()" :key="item.id" class="relative rounded-2xl border-2 bg-white p-7 text-left transition duration-300 hover:-translate-y-1 hover:shadow-luxury" :class="selectedTier === item.tier ? 'border-gold shadow-gold' : 'border-charcoal/10'" data-reveal @click="selectPackage(item.tier)"><span v-if="item.popular" class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-gold px-4 py-1 text-[10px] font-bold uppercase tracking-widest text-emerald-dark">Most loved</span><span class="flex items-center justify-between"><span class="text-[11px] font-bold uppercase tracking-[0.2em] text-gold-dark">{{ item.tier }}</span><span class="flex h-6 w-6 items-center justify-center rounded-full border" :class="selectedTier === item.tier ? 'border-gold bg-gold text-emerald-dark' : 'border-charcoal/20 text-transparent'">✓</span></span><h2 class="mt-4 font-display text-3xl text-emerald-dark">{{ item.name }}</h2><p class="mt-2 min-h-12 text-sm italic leading-6 text-charcoal/55">{{ item.tagline }}</p><p class="mt-5 font-display text-3xl font-semibold text-emerald-dark">{{ formatMoney(state.currency === 'USD' ? item.priceUsd : item.priceEtb, state.currency) }}</p><p class="mt-1 text-xs text-charcoal/40">Coordination & presentation</p><ul class="mt-6 space-y-3 border-t border-charcoal/10 pt-6"><li v-for="service in item.includedServices" :key="service" class="flex gap-3 text-sm leading-6 text-charcoal/65"><span class="text-gold-dark">✓</span>{{ service }}</li></ul><span class="mt-7 flex items-center justify-center rounded-full py-3 text-sm font-bold" :class="selectedTier === item.tier ? 'bg-emerald text-ivory' : 'bg-cream text-emerald-dark'">{{ selectedTier === item.tier ? 'Selected' : 'Choose ' + item.tier }}</span></button></div></div></section>
    <section class="border-y border-charcoal/10 bg-white py-16"><div class="site-container grid gap-10 lg:grid-cols-[1fr_360px]"><div class="space-y-8">
        <div class="form-section" data-reveal><div class="mb-6 flex items-center gap-4"><span class="step-number">1</span><div><h2 class="font-display text-2xl text-emerald-dark">Make it personal</h2><p class="mt-1 text-sm text-charcoal/50">Optional extras for your {{ selectedPackage.name }}.</p></div></div><div class="grid gap-4 sm:grid-cols-2"><button v-for="addon in availableAddons" :key="addon.id" class="rounded-xl border p-4 text-left transition" :class="state.config.addonIds.includes(addon.id) ? 'border-gold bg-gold/10' : 'border-charcoal/10 hover:border-gold/50'" @click="toggleAddon(addon.id)"><span class="flex items-start justify-between gap-3"><span class="font-bold text-emerald-dark">{{ addon.name }}</span><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded border text-xs" :class="state.config.addonIds.includes(addon.id) ? 'border-gold bg-gold text-emerald-dark' : 'border-charcoal/20 text-transparent'">✓</span></span><span class="mt-2 block text-xs leading-5 text-charcoal/50">{{ addon.description }}</span><span class="mt-3 block text-sm font-bold text-gold-dark">+ {{ formatMoney(state.currency === 'USD' ? addon.priceUsd : addon.priceEtb, state.currency) }}</span></button></div></div>
        <div v-if="selectedPackage.requiresArtist" class="form-section" data-reveal><div class="mb-6 flex items-center gap-4"><span class="step-number">2</span><div><h2 class="font-display text-2xl text-emerald-dark">Choose their moment</h2><p class="mt-1 text-sm text-charcoal/50">Select an artist. Their performance fee is added separately.</p></div></div><div class="grid gap-4 sm:grid-cols-3"><button v-for="artist in availableArtists" :key="artist.id" class="overflow-hidden rounded-xl border text-left transition" :class="state.config.artistId === artist.id ? 'border-gold ring-2 ring-gold/20' : 'border-charcoal/10'" @click="state.config.artistId = artist.id"><div class="relative aspect-square"><img :src="artist.avatar" :alt="artist.name" class="h-full w-full object-cover" /><span v-if="state.config.artistId === artist.id" class="absolute right-3 top-3 flex h-7 w-7 items-center justify-center rounded-full bg-gold text-emerald-dark">✓</span></div><div class="p-4"><h3 class="font-display text-xl text-emerald-dark">{{ artist.name }}</h3><p class="mt-1 text-xs capitalize text-charcoal/45">{{ artist.role }}</p><p class="mt-3 text-sm font-bold text-gold-dark">{{ formatMoney(state.currency === 'USD' ? artist.feeUsd : artist.feeEtb, state.currency) }}</p><AppLink :href="`/artists/${artist.slug}`" class="mt-2 inline-block text-xs text-charcoal/50 underline" @click.stop>View profile</AppLink></div></button></div></div>
        <div class="form-section" data-reveal><div class="mb-6 flex items-center gap-4"><span class="step-number">{{ selectedPackage.requiresArtist ? '3' : '2' }}</span><div><h2 class="font-display text-2xl text-emerald-dark">Pick the perfect day</h2><p class="mt-1 text-sm text-charcoal/50">We’ll confirm the final time window with you.</p></div></div><label for="surprise-date" class="field-label">Preferred surprise date <span class="required">*</span></label><input id="surprise-date" v-model="state.config.deliveryDate" type="date" :min="minDate" class="field max-w-sm" /><p v-if="state.config.artistId && state.config.deliveryDate && availableArtists.find(a => a.id === state.config.artistId)?.unavailableDates?.includes(state.config.deliveryDate)" class="field-error">This artist is unavailable on that date. Please choose another day.</p></div>
    </div><aside class="lg:sticky lg:top-28 lg:self-start"><div class="rounded-2xl bg-emerald-dark p-6 text-ivory shadow-luxury"><p class="eyebrow text-gold">Your surprise</p><h2 class="mt-3 font-display text-2xl">{{ selectedPackage.name }}</h2><div class="mt-6 space-y-3 border-b border-white/15 pb-5 text-sm"><div class="flex justify-between gap-4"><span class="text-ivory/60">Package</span><span>{{ formatMoney(packageFee, state.currency) }}</span></div><div v-if="artistFee" class="flex justify-between gap-4"><span class="text-ivory/60">Artist fee</span><span>{{ formatMoney(artistFee, state.currency) }}</span></div><div v-if="addonsFee" class="flex justify-between gap-4"><span class="text-ivory/60">Personal extras</span><span>{{ formatMoney(addonsFee, state.currency) }}</span></div></div><div class="my-5 flex justify-between font-display text-2xl"><span>Experience total</span><span class="text-gold">{{ formatMoney(configTotal, state.currency) }}</span></div><p class="mb-5 text-xs leading-5 text-ivory/45">Gift subtotal and delivery are calculated at checkout.</p><p v-if="error" class="mb-4 rounded-lg bg-red-400/15 p-3 text-xs leading-5 text-red-100" role="alert">{{ error }}</p><button class="btn-gold w-full" @click="continueToCheckout">Continue to Checkout →</button><p class="mt-4 text-center text-[11px] text-ivory/45">No payment required yet</p></div></aside></div></section>
</StoreLayout></template>

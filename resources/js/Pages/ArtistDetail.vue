<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { computed } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { allOccasionCollections, artistServiceLabel, artists, findArtist, pageProps } from '@/Lib/data';
import { t } from '@/Lib/i18n';
import { useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';
import { previewMode } from '@/Lib/environment';

const slug = window.location.pathname.split('/').filter(Boolean).pop();
const artist = computed(() => findArtist(slug));
usePageTitle(computed(() => artist.value?.name ?? 'Artist not found'));
const { state } = useShop();
const related = computed(() => artist.value ? artists().filter((item) => item.id !== artist.value?.id).slice(0, 2) : []);
const assignedOccasions = computed(() => {
    if (!artist.value) return [];
    if (!previewMode) return pageProps().occasions ?? [];
    return allOccasionCollections().filter((occasion) => occasion.artistIds?.includes(artist.value!.id));
});
</script>

<template><StoreLayout>
    <section v-if="!artist" class="section-space bg-ivory"><div class="site-container max-w-2xl rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-20 text-center"><h1 class="font-display text-4xl text-emerald-dark">{{ t("This artist profile isn’t available.") }}</h1><p class="mt-4 text-sm leading-7 text-charcoal/55">{{ t("Meet our current artists and explore the occasions they support.") }}</p><AppLink href="/artists" class="btn-forest mt-7"><IconLabel :text='t("Meet current artists →")' icon="arrow-right" /></AppLink></div></section>
    <template v-else>
        <section class="bg-ivory py-10 lg:py-16"><div class="site-container"><nav class="mb-8 flex gap-2 text-xs text-charcoal/45" :aria-label="t('Breadcrumb')"><AppLink href="/">{{ t("Home") }}</AppLink><span>/</span><AppLink href="/artists">{{ t("Artists") }}</AppLink><span>/</span><span class="text-emerald-dark">{{ artist.name }}</span></nav><div class="grid items-start gap-10 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16"><div class="relative lg:sticky lg:top-28" data-hero><div class="aspect-[4/4.8] overflow-hidden rounded-2xl bg-sand shadow-luxury"><img :src="artist.avatar" :alt="artist.name" class="h-full w-full object-cover object-top" /></div><span class="absolute left-5 top-5 rounded-full px-4 py-2 text-[10px] font-bold uppercase tracking-widest" :class="artist.available ? 'bg-emerald text-ivory' : 'bg-charcoal text-ivory'">{{ artist.available ? t('Available for occasion bookings') : t('Currently fully booked') }}</span><div class="absolute -bottom-5 right-5 rounded-xl bg-gold px-5 py-3 text-emerald-deep shadow-lg"><p class="text-[9px] font-bold uppercase tracking-widest">{{ t("Verified Kima artist") }}</p><p class="mt-1 font-display text-lg">{{ t("Talent with heart") }}</p></div></div>
            <div class="lg:pt-5" data-hero><p class="eyebrow">{{ t(artist.role) }} · {{ t('Ethiopia') }}</p><h1 class="mt-4 font-display text-5xl leading-tight text-emerald-dark sm:text-6xl">{{ artist.name }}</h1><p v-if="artist.stageName && artist.stageName !== artist.name" class="mt-2 text-sm text-charcoal/45">{{ t('Also known as {name}', { name: artist.stageName }) }}</p><p class="mt-7 text-base leading-8 text-charcoal/65">{{ artist.bio }}</p><h2 class="font-display text-2xl text-emerald-dark">{{ t('Services {name} offers', { name: artist.name.split(' ')[0] ?? '' }) }}</h2><div class="mt-4 grid gap-3 sm:grid-cols-2"><div v-for="service in artist.services" :key="service" class="flex items-center gap-3 rounded-xl border border-charcoal/10 bg-white p-4 text-sm font-semibold text-charcoal/70"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gold/15 text-gold-dark"><IconLabel icon="check" /></span>{{ artistServiceLabel(artist, service) }}</div></div><div class="mt-8 rounded-2xl bg-emerald-dark p-6 text-ivory sm:p-7"><p class="text-xs uppercase tracking-widest text-ivory/50">{{ t("Artist participation fee from") }}</p><p class="mt-2 font-display text-4xl text-gold">{{ formatMoney(state.currency === 'USD' ? artist.feeUsd : artist.feeEtb, state.currency) }}</p><p class="mt-3 text-xs leading-6 text-ivory/55">{{ t("This fee is separate from the occasion gift bundle and service tier. VIP and VVIP require an assigned artist; Standard is delivery-person-only. Availability is verified again during occasion checkout.") }}</p></div></div>
        </div></div></section>

        <section class="border-t border-charcoal/10 bg-white py-14"><div class="site-container max-w-6xl"><p class="eyebrow">{{ t('Start with an occasion') }}</p><h2 class="mt-2 font-display text-3xl text-emerald-dark">{{ t('Occasions assigned to {name}', { name: artist.name }) }}</h2><p class="mt-3 max-w-2xl text-sm leading-7 text-charcoal/55">{{ t("Choose one of these occasions to select a preconfigured gift bundle and a separate service tier. This profile cannot create an artist-only order.") }}</p>
            <div v-if="assignedOccasions.length" class="mt-7 grid gap-5 md:grid-cols-2 xl:grid-cols-3"><article v-for="occasion in assignedOccasions" :key="occasion.id" class="flex flex-col rounded-2xl border border-charcoal/10 bg-ivory/60 p-5"><img :src="occasion.image || '/images/hero-surprise.jpg'" :alt="occasion.name" class="aspect-[16/9] w-full rounded-xl object-cover" /><h3 class="mt-4 font-display text-2xl text-emerald-dark">{{ occasion.name }}</h3><p class="mt-2 flex-1 text-sm leading-6 text-charcoal/55">{{ occasion.description }}</p><p class="mt-4 text-xs font-bold" :class="occasion.packageCount ? 'text-emerald-dark' : 'text-gold-dark'">{{ occasion.packageCount ? t('{count} preconfigured gift bundles', { count: occasion.packageCount }) : t('Gift bundles are being curated for this occasion') }}</p><AppLink :href="`/occasions/${occasion.slug}`" class="btn-forest mt-5 w-full"><IconLabel :text="occasion.packageCount ? t('Choose an occasion bundle →') : t('View occasion →')" icon="arrow-right" /></AppLink></article></div>
            <div v-else class="mt-7 rounded-2xl border border-dashed border-charcoal/20 bg-ivory p-8 text-center"><p class="text-sm leading-6 text-charcoal/55">{{ t('{name} is not currently assigned to an active occasion. An administrator must assign the artist before VIP or VVIP checkout can use this profile.', { name: artist.name }) }}</p><AppLink href="/#occasions" class="btn-outline mt-5">{{ t('Explore current occasions') }}</AppLink></div>
        </div></section>

        <section v-if="related.length" class="border-t border-charcoal/10 bg-ivory py-16"><div class="site-container"><h2 class="mb-8 font-display text-3xl text-emerald-dark">{{ t("You may also love") }}</h2><div class="grid gap-6 sm:grid-cols-2"><AppLink v-for="item in related" :key="item.id" :href="`/artists/${item.slug}`" class="group flex items-center gap-5 rounded-2xl border border-charcoal/10 bg-white p-4 transition hover:border-gold"><img :src="item.avatar" :alt="item.name" class="h-24 w-24 rounded-xl object-cover object-top" /><div><p class="text-[10px] font-bold uppercase tracking-widest text-gold-dark">{{ t(item.role) }}</p><h3 class="mt-1 font-display text-2xl text-emerald-dark">{{ item.name }}</h3><span class="mt-2 inline-block text-xs font-semibold text-charcoal/50"><IconLabel :text='t("View profile →")' icon="arrow-right" /></span></div></AppLink></div></div></section>
    </template>
</StoreLayout></template>

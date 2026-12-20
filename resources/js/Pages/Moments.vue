<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import RatingStars from '@/Components/UI/RatingStars.vue';
import { t } from '@/Lib/i18n';
import { computed, ref, watch } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import AppModal from '@/Components/UI/AppModal.vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { canonicalMoment, moments } from '@/Lib/data';
import { locale } from '@/Stores/useLocale';
import type { Moment } from '@/Types';

usePageTitle('Captured Moments');
const params = new URLSearchParams(window.location.search);
const requestedMoment = Number(params.get('moment'));
const filter = ref('all');
const artistFilter = ref('all');
const selected = ref<Moment | null>(moments().find((moment) => moment.id === requestedMoment) ?? null);
const artistOptions = computed(() => {
    const names = new Map<string, string>();
    moments().forEach((moment) => {
        const value = canonicalMoment(moment).artistName;
        if (value && !names.has(value)) names.set(value, moment.artistName ?? value);
    });
    return [
        { label: 'All artists', value: 'all' },
        ...[...names.entries()].map(([value, label]) => ({ label, value })).sort((a, b) => a.value.localeCompare(b.value)),
    ];
});
const filtered = computed(() => moments().filter((moment) => (filter.value === 'all' || moment.tier === filter.value)
    && (artistFilter.value === 'all' || canonicalMoment(moment).artistName === artistFilter.value)));
watch(locale, () => {
    if (selected.value) selected.value = moments().find((moment) => moment.id === selected.value?.id) ?? null;
});
</script>

<template><StoreLayout>
    <section class="page-hero"><div class="site-container relative" data-hero><p class="eyebrow justify-center text-gold">{{ t("Shared with permission") }}</p><h1 class="mt-5 font-display text-5xl md:text-6xl">{{ t("Captured Moments") }}</h1><p class="mx-auto mt-5 max-w-2xl text-base leading-8 text-ivory/65">{{ t("The gasps, the tears, the smiles. Real Kima surprises, told by the people who lived them.") }}</p></div></section>
    <section class="section-space bg-ivory"><div class="site-container">
        <div class="mb-10 flex flex-col justify-between gap-5 lg:flex-row lg:items-end"><SectionHeader eyebrow="Stories of connection" title="Love, caught on camera" class="mb-0 text-left" align="left" /><div class="flex shrink-0 flex-col gap-3 sm:flex-row sm:items-center"><div class="flex flex-wrap gap-2"><button v-for="item in [{id:'all',label:'All tiers'},{id:'standard',label:'Standard'},{id:'vip',label:'VIP'},{id:'vvip',label:'VVIP'}]" :key="item.id" class="rounded-full px-4 py-2 text-xs font-bold" :class="filter === item.id ? 'bg-emerald text-ivory' : 'bg-white text-charcoal/55 ring-1 ring-charcoal/10'" @click="filter = item.id">{{ t(item.label) }}</button></div><AppSelect v-model="artistFilter" :options="artistOptions" :searchable="false" :aria-label="t('Filter moments by artist')" class="w-44" /></div></div>
        <div v-if="filtered.length" class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3"><button v-for="moment in filtered" :key="moment.id" class="group overflow-hidden rounded-2xl border border-charcoal/10 bg-white text-left shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-luxury" data-reveal @click="selected = moment"><div class="relative aspect-[4/3.6] overflow-hidden bg-emerald-deep"><video v-if="moment.mediaType === 'video'" :src="moment.videoUrl || moment.media" :poster="moment.videoUrl ? moment.media : undefined" muted preload="metadata" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" /><img v-else :src="moment.media" :alt="moment.title" class="h-full w-full object-cover transition duration-700 group-hover:scale-105" loading="lazy" /><div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-emerald-deep/60 via-transparent to-transparent" /><span class="absolute left-4 top-4 rounded-full bg-ivory/90 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-emerald-dark">{{ t('{tier} surprise', { tier: t(moment.tier) }) }}</span><span v-if="moment.mediaType === 'video'" class="absolute bottom-4 right-4 flex h-12 w-12 items-center justify-center rounded-full bg-gold text-emerald-dark shadow-lg transition group-hover:scale-110"><IconLabel icon="play" text="" class="ml-1 text-xl" /></span></div><div class="p-6"><div class="text-xs tracking-[0.18em] text-gold"><RatingStars :rating="moment.rating" star-class="h-3.5 w-3.5" /></div><h2 class="mt-3 font-display text-2xl text-emerald-dark">{{ moment.title }}</h2><p class="mt-3 line-clamp-3 text-sm italic leading-6 text-charcoal/55">“{{ moment.quote }}”</p><div class="mt-5 flex items-center justify-between border-t border-charcoal/10 pt-4"><div><p class="text-xs font-bold text-charcoal/70">{{ moment.customerName }}</p><p class="mt-1 text-[10px] text-charcoal/40">{{ moment.customerLocation }}<IconLabel icon="arrow-right" />{{ moment.recipientCity }}</p><p v-if="moment.artistName" class="mt-1 text-[10px] text-gold-dark">{{ t('with {name}', { name: moment.artistName }) }}</p></div><span class="text-xs font-bold text-gold-dark"><IconLabel :text='t("Read story →")' icon="arrow-right" /></span></div></div></button></div>
        <div v-else class="rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-20 text-center"><h2 class="font-display text-3xl text-emerald-dark">{{ t("No stories match these filters.") }}</h2><p class="mt-3 text-sm text-charcoal/55">{{ t("Choose another tier or artist, or explore all captured moments.") }}</p><button class="btn-forest mt-6" @click="filter = 'all'; artistFilter = 'all'">{{ t("Show all stories") }}</button></div>
    </div></section>
    <section class="bg-emerald-dark py-16 text-center text-ivory"><div class="site-container" data-reveal><p class="eyebrow justify-center text-gold">{{ t("Your story could be next") }}</p><h2 class="mx-auto mt-4 max-w-2xl font-display text-4xl leading-tight">{{ t("Who would you love to surprise?") }}</h2><p class="mx-auto mt-4 max-w-xl text-sm leading-7 text-ivory/60">{{ t("From a small thoughtful gift to a full artist experience, we’ll help you create the moment.") }}</p><AppLink href="/surprise-packages" class="btn-gold mt-7"><IconLabel :text='t("Plan Your Surprise →")' icon="arrow-right" /></AppLink></div></section>
    <AppModal :open="!!selected" :title="selected?.title ?? 'Captured moment'" wide @close="selected = null"><div v-if="selected"><div class="relative aspect-video overflow-hidden rounded-xl bg-emerald-deep"><video v-if="selected.mediaType === 'video'" :src="selected.videoUrl || selected.media" :poster="selected.videoUrl ? selected.media : undefined" controls preload="metadata" class="h-full w-full object-contain">{{ t("Your browser does not support this celebration video.") }}</video><img v-else :src="selected.media" :alt="selected.title" class="h-full w-full object-cover" /><div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-emerald-deep/80 via-transparent to-transparent" /><div class="pointer-events-none absolute bottom-0 left-0 p-6 text-ivory sm:p-8"><p class="text-xs font-bold uppercase tracking-widest text-gold">{{ t('{tier} surprise', { tier: t(selected.tier) }) }} · {{ selected.recipientCity }}</p><p v-if="selected.artistName" class="mt-2 text-sm">{{ t('With {name}', { name: selected.artistName }) }}</p></div></div><div class="mt-7 grid gap-6 md:grid-cols-[1fr_220px]"><div><div class="text-gold"><RatingStars :rating="selected.rating" /></div><blockquote class="mt-4 font-display text-2xl italic leading-relaxed text-emerald-dark">“{{ selected.quote }}”</blockquote><p class="mt-5 text-sm font-bold">{{ selected.customerName }}</p><p class="mt-1 text-xs text-charcoal/45">{{ selected.customerLocation }}</p></div><div class="rounded-xl bg-cream p-5"><p class="text-xs font-bold uppercase tracking-widest text-gold-dark">{{ t("Create your own") }}</p><p class="mt-3 text-sm leading-6 text-charcoal/60">{{ t("Make someone’s day with a Kima surprise.") }}</p><AppLink href="/surprise-packages" class="btn-forest mt-5 w-full text-xs" @click="selected = null">{{ t("Plan a Surprise") }}</AppLink></div></div><p class="mt-6 border-t border-charcoal/10 pt-4 text-[11px] leading-5 text-charcoal/40">{{ t("Shared with the customer’s permission. Names and images are used only with consent.") }}</p></div></AppModal>
</StoreLayout></template>

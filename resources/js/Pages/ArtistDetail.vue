<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { computed, ref } from 'vue';
import StoreLayout from '@/Components/Layout/StoreLayout.vue';
import AppLink from '@/Components/UI/AppLink.vue';
import AppModal from '@/Components/UI/AppModal.vue';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect from '@/Components/UI/AppSelect.vue';
import AppDatePicker from '@/Components/UI/AppDatePicker.vue';
import { usePageTitle } from '@/Composables/usePageTitle';
import { artists, artistServiceLabel, artistServiceOptions, findArtist, packages } from '@/Lib/data';
import { formatDisplayDate, t } from '@/Lib/i18n';
import { useShop } from '@/Stores/useShop';
import { formatMoney } from '@/Lib/pricing';
import { navigate, previewMode } from '@/Lib/environment';

const slug = window.location.pathname.split('/').filter(Boolean).pop();
const artist = computed(() => findArtist(slug));
usePageTitle(computed(() => artist.value?.name ?? 'Artist not found'));
const { state } = useShop();
const bookingOpen = ref(false);
const booked = ref(false);
const checkingAvailability = ref(false);
const selectedService = ref(artist.value?.services[0] ?? '');
const date = ref(state.config.deliveryDate ?? '');
const error = ref('');
const minDate = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
const unavailable = computed(() => !!artist.value?.unavailableDates?.includes(date.value));
const related = computed(() => artist.value ? artists().filter((item) => item.id !== artist.value?.id).slice(0, 2) : []);
let availabilityRequest = 0;

function openBooking(): void { booked.value = false; error.value = ''; bookingOpen.value = true; }
async function submitBooking(): Promise<void> {
    if (!artist.value) return;
    error.value = '';
    if (!artist.value.available) { error.value = 'This artist is not accepting bookings.'; return; }
    if (!selectedService.value || !artist.value.services.includes(selectedService.value)) { error.value = 'Choose one of this artist’s services.'; return; }
    if (!date.value || date.value < minDate) { error.value = 'Choose a future date after today.'; return; }
    if (unavailable.value) { error.value = 'This date is unavailable. Please choose another.'; return; }
    const request = ++availabilityRequest;
    checkingAvailability.value = true;
    try {
        let available = true;
        if (!previewMode) {
            const response = await fetch(`/api/v1/artists/${artist.value.id}/availability?date=${encodeURIComponent(date.value)}`, {
                credentials: 'same-origin', headers: { 'Accept': 'application/json' },
            });
            const result = await response.json() as { available?: boolean; message?: string; errors?: Record<string, string[]> };
            if (request !== availabilityRequest) return;
            if (!response.ok) throw new Error(result.message ?? Object.values(result.errors ?? {})[0]?.[0] ?? 'Availability could not be checked.');
            available = result.available === true;
        }
        if (!available) { error.value = 'This date is unavailable. Please choose another.'; return; }
        const packageForArtist = packages().find((item) => item.requiresArtist && item.slug === state.config.packageSlug)
            ?? packages().find((item) => item.requiresArtist);
        if (!packageForArtist) { error.value = 'No artist-assisted surprise package is currently available.'; return; }
        state.config.packageSlug = packageForArtist.slug;
        state.config.artistId = artist.value.id;
        state.config.artistService = selectedService.value;
        state.config.deliveryDate = date.value;
        booked.value = true;
    } catch (exception) {
        if (request === availabilityRequest) error.value = exception instanceof Error ? exception.message : 'Availability could not be checked. Please try again.';
    } finally {
        if (request === availabilityRequest) checkingAvailability.value = false;
    }
}
function continueBooking(): void { bookingOpen.value = false; navigate('/checkout'); }
</script>

<template><StoreLayout>
    <section v-if="!artist" class="section-space bg-ivory"><div class="site-container max-w-2xl rounded-2xl border border-dashed border-charcoal/20 bg-white px-6 py-20 text-center"><h1 class="font-display text-4xl text-emerald-dark">{{ t("This artist profile isn’t available.") }}</h1><p class="mt-4 text-sm leading-7 text-charcoal/55">{{ t("It may have been removed or unpublished. Meet our current artists and find the right personal surprise.") }}</p><AppLink href="/artists" class="btn-forest mt-7"><IconLabel :text='t("Meet current artists →")' icon="arrow-right" /></AppLink></div></section>
    <template v-else>
        <section class="bg-ivory py-10 lg:py-16"><div class="site-container"><nav class="mb-8 flex gap-2 text-xs text-charcoal/45" :aria-label="t('Breadcrumb')"><AppLink href="/">{{ t("Home") }}</AppLink><span>/</span><AppLink href="/artists">{{ t("Artists") }}</AppLink><span>/</span><span class="text-emerald-dark">{{ artist.name }}</span></nav><div class="grid items-start gap-10 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16"><div class="relative lg:sticky lg:top-28" data-hero><div class="aspect-[4/4.8] overflow-hidden rounded-2xl bg-sand shadow-luxury"><img :src="artist.avatar" :alt="artist.name" class="h-full w-full object-cover object-top" /></div><span class="absolute left-5 top-5 rounded-full px-4 py-2 text-[10px] font-bold uppercase tracking-widest" :class="artist.available ? 'bg-emerald text-ivory' : 'bg-charcoal text-ivory'">{{ artist.available ? t('Available for bookings') : t('Currently fully booked') }}</span><div class="absolute -bottom-5 right-5 rounded-xl bg-gold px-5 py-3 text-emerald-deep shadow-lg"><p class="text-[9px] font-bold uppercase tracking-widest">{{ t("Verified Kima artist") }}</p><p class="mt-1 font-display text-lg">{{ t("Talent with heart") }}</p></div></div>
            <div class="lg:pt-5" data-hero><p class="eyebrow">{{ t(artist.role) }} · {{ t('Ethiopia') }}</p><h1 class="mt-4 font-display text-5xl leading-tight text-emerald-dark sm:text-6xl">{{ artist.name }}</h1><p v-if="artist.stageName && artist.stageName !== artist.name" class="mt-2 text-sm text-charcoal/45">{{ t('Also known as {name}', { name: artist.stageName }) }}</p><p class="mt-7 text-base leading-8 text-charcoal/65">{{ artist.bio }}</p><blockquote class="my-8 border-l-2 border-gold pl-6 font-display text-2xl italic leading-relaxed text-emerald-dark">{{ t("“The best surprises aren’t about grand gestures. They’re about making someone feel truly seen.”") }}</blockquote><h2 class="font-display text-2xl text-emerald-dark">{{ t('Book {name} for', { name: artist.name.split(' ')[0] ?? '' }) }}</h2><div class="mt-4 grid gap-3 sm:grid-cols-2"><div v-for="service in artist.services" :key="service" class="flex items-center gap-3 rounded-xl border border-charcoal/10 bg-white p-4 text-sm font-semibold text-charcoal/70"><span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gold/15 text-gold-dark"><IconLabel icon="check" /></span>{{ artistServiceLabel(artist, service) }}</div></div><div class="mt-8 rounded-2xl bg-emerald-dark p-6 text-ivory sm:p-7"><div class="flex flex-col justify-between gap-5 sm:flex-row sm:items-center"><div><p class="text-xs uppercase tracking-widest text-ivory/50">{{ t("Appearance fee from") }}</p><p class="mt-2 font-display text-4xl text-gold">{{ formatMoney(state.currency === 'USD' ? artist.feeUsd : artist.feeEtb, state.currency) }}</p><p class="mt-2 text-xs text-ivory/45">{{ t("Final quote depends on location and service.") }}</p></div><button class="btn-gold shrink-0" :disabled="!artist.available || !artist.services.length" @click="openBooking"><IconLabel :text='t("Check Availability →")' icon="arrow-right" /></button></div></div><div class="mt-6 flex items-start gap-3 rounded-xl bg-cream/70 p-4 text-xs leading-6 text-charcoal/55"><span class="text-gold-dark"><IconLabel icon="diamond" /></span><p>{{ t("Your date is not charged until our coordinator confirms artist availability, location, and the final service details with you.") }}</p></div></div>
        </div></div></section>
        <section v-if="related.length" class="border-t border-charcoal/10 bg-white py-16"><div class="site-container"><h2 class="mb-8 font-display text-3xl text-emerald-dark">{{ t("You may also love") }}</h2><div class="grid gap-6 sm:grid-cols-2"><AppLink v-for="item in related" :key="item.id" :href="`/artists/${item.slug}`" class="group flex items-center gap-5 rounded-2xl border border-charcoal/10 p-4 transition hover:border-gold"><img :src="item.avatar" :alt="item.name" class="h-24 w-24 rounded-xl object-cover object-top" /><div><p class="text-[10px] font-bold uppercase tracking-widest text-gold-dark">{{ t(item.role) }}</p><h3 class="mt-1 font-display text-2xl text-emerald-dark">{{ item.name }}</h3><span class="mt-2 inline-block text-xs font-semibold text-charcoal/50"><IconLabel :text='t("View profile →")' icon="arrow-right" /></span></div></AppLink></div></div></section>
        <AppModal :open="bookingOpen" :title="booked ? t('Your artist is selected') : t('Book {name}', { name: artist.name })" @close="bookingOpen = false; availabilityRequest++">
            <div v-if="!booked"><p class="mb-6 text-sm leading-6 text-charcoal/55">{{ t("Choose a service and date. We’ll check the live booking calendar before adding this selection to your checkout.") }}</p><div class="grid gap-4 sm:grid-cols-2"><FormField label="Preferred date" for="booking-date" required><AppDatePicker id="booking-date" v-model="date" :min-date="minDate" :disabled-dates="artist.unavailableDates ?? []" /><p v-if="unavailable" class="field-error">{{ t("Artist unavailable on this date.") }}</p></FormField><FormField label="Service" for="booking-service" required><AppSelect id="booking-service" v-model="selectedService" :options="artistServiceOptions(artist)" :searchable="false" /></FormField></div><p v-if="error" class="field-error mt-4" role="alert">{{ t(error) }}</p><button class="btn-gold mt-6 w-full" :disabled="checkingAvailability" @click="submitBooking">{{ checkingAvailability ? t('Checking live availability…') : t('Check Availability') }}</button></div>
            <div v-else class="py-4 text-center"><span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald/10 text-3xl text-emerald"><IconLabel icon="check" /></span><h3 class="mt-5 font-display text-3xl text-emerald-dark">{{ t("Your date is available.") }}</h3><p class="mx-auto mt-3 max-w-sm text-sm leading-7 text-charcoal/55">{{ t('Your selection for {date} is ready. Continue to checkout to add recipient details and confirm your surprise. Availability is verified again when the order is placed.', { date: formatDisplayDate(date) }) }}</p><div class="mt-6 rounded-xl bg-cream p-4 text-left text-sm"><div class="flex justify-between gap-4"><span class="text-charcoal/50">{{ t("Artist") }}</span><strong>{{ artist.name }}</strong></div><div class="mt-2 flex justify-between gap-4"><span class="text-charcoal/50">{{ t("Service") }}</span><strong>{{ artistServiceLabel(artist, selectedService) }}</strong></div></div><button class="btn-forest mt-6 w-full" @click="continueBooking"><IconLabel :text='t("Continue to Checkout →")' icon="arrow-right" /></button></div>
        </AppModal>
    </template>
</StoreLayout></template>

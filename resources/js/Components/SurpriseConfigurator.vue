<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { addons, artists, packages, products } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { formatMoney, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { useShop } from '@/Stores/useShop';
import type { CartQuoteItem, CartTotals, Currency } from '@/Types';

const props = withDefaults(defineProps<{
    quoteItems?: CartQuoteItem[];
    requirePackage?: boolean;
    checkoutAction?: boolean;
}>(), {
    quoteItems: undefined,
    requirePackage: false,
    checkoutAction: false,
});
const emit = defineEmits<{ checkout: [] }>();

const { state, subtotal, deliveryFee } = useShop();
const serverQuote = ref<CartTotals | null>(null);
const quoting = ref(false);
const quoteError = ref('');
const availability = ref<'idle' | 'checking' | 'available' | 'unavailable' | 'error'>('idle');
const availabilityMessage = ref('');
let timer: number | undefined;
let requestVersion = 0;

const selectedPackage = computed(() => packages().find((item) => item.slug === state.config.packageSlug) ?? null);
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId) ?? null);
const selectedAddons = computed(() => addons().filter((item) => state.config.addonIds.includes(item.id)));
const availableAddons = computed(() => selectedPackage.value
    ? addons().filter((item) => item.applicableTiers.includes(selectedPackage.value!.tier))
    : []);
const availableArtists = computed(() => artists().filter((artist) => artist.available));
const minDate = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
const items = computed<CartQuoteItem[]>(() => props.quoteItems ?? state.items.map((item) => ({
    product_id: item.product.id,
    quantity: item.quantity,
    options: item.selectedOptions,
})));
const hasSelection = computed(() => items.value.length > 0 || !!selectedPackage.value);

const clientQuote = computed<CartTotals>(() => {
    const giftSubtotal = props.quoteItems
        ? items.value.reduce((sum, item) => {
            const product = products().find((candidate) => candidate.id === item.product_id);
            if (!product) return sum;
            const unit = productPrice(product, state.currency) + selectedOptionsPrice(product, item.options, state.currency);
            return sum + unit * item.quantity;
        }, 0)
        : subtotal.value;
    const packageTotal = selectedPackage.value
        ? state.currency === 'USD' ? selectedPackage.value.priceUsd : selectedPackage.value.priceEtb
        : 0;
    const artistTotal = selectedArtist.value
        ? state.currency === 'USD' ? selectedArtist.value.feeUsd : selectedArtist.value.feeEtb
        : 0;
    const addonTotal = selectedAddons.value.reduce((sum, addon) => sum + (state.currency === 'USD' ? addon.priceUsd : addon.priceEtb), 0);
    const delivery = hasSelection.value ? deliveryFee.value : 0;

    return {
        currency: state.currency,
        subtotal: giftSubtotal,
        packageFee: packageTotal,
        artistFee: artistTotal,
        addonsFee: addonTotal,
        deliveryFee: delivery,
        total: giftSubtotal + packageTotal + artistTotal + addonTotal + delivery,
    };
});
const displayQuote = computed(() => serverQuote.value ?? clientQuote.value);

function money(value: number): string {
    return formatMoney(value, displayQuote.value.currency);
}

function selectPackage(slug: string | null): void {
    state.config.packageSlug = slug;
    const tier = packages().find((item) => item.slug === slug)?.tier;
    state.config.addonIds = state.config.addonIds.filter((id) => addons().some((addon) => addon.id === id && addon.applicableTiers.includes(tier!)));
    if (!packages().find((item) => item.slug === slug)?.requiresArtist) {
        state.config.artistId = null;
        state.config.artistService = null;
    }
    quoteError.value = '';
}

function toggleAddon(id: number): void {
    state.config.addonIds = state.config.addonIds.includes(id)
        ? state.config.addonIds.filter((item) => item !== id)
        : [...state.config.addonIds, id];
}

function selectArtist(id: number): void {
    state.config.artistId = id;
    const artist = artists().find((item) => item.id === id);
    if (artist && !artist.services.includes(state.config.artistService ?? '')) {
        state.config.artistService = artist.services[0] ?? null;
    }
}

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
}

function errorMessage(result: { message?: string; errors?: Record<string, string[]> }): string {
    return result.message ?? Object.values(result.errors ?? {})[0]?.[0] ?? 'The surprise configuration could not be calculated.';
}

async function refresh(): Promise<void> {
    const version = ++requestVersion;
    serverQuote.value = null;
    quoteError.value = '';
    availabilityMessage.value = '';

    if (!hasSelection.value) {
        availability.value = 'idle';
        quoting.value = false;
        return;
    }
    if (selectedPackage.value?.requiresArtist && !selectedArtist.value) {
        quoteError.value = 'Choose an artist for this surprise package.';
        quoting.value = false;
        return;
    }
    if (selectedArtist.value && !state.config.deliveryDate) {
        quoteError.value = 'Choose the surprise date to check artist availability.';
        quoting.value = false;
        return;
    }

    if (selectedArtist.value && state.config.deliveryDate) {
        availability.value = 'checking';
        if (previewMode) {
            const unavailable = selectedArtist.value.unavailableDates?.includes(state.config.deliveryDate);
            availability.value = unavailable ? 'unavailable' : 'available';
            if (unavailable) {
                availabilityMessage.value = 'This artist is unavailable on the selected date.';
                quoting.value = false;
                return;
            }
        } else {
            try {
                const response = await fetch(`/api/v1/artists/${selectedArtist.value.id}/availability?date=${encodeURIComponent(state.config.deliveryDate)}`, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                const result = await response.json() as { available?: boolean; message?: string; errors?: Record<string, string[]> };
                if (version !== requestVersion) return;
                if (!response.ok) throw new Error(errorMessage(result));
                availability.value = result.available ? 'available' : 'unavailable';
                if (!result.available) {
                    availabilityMessage.value = 'This artist is already booked or unavailable on the selected date.';
                    quoting.value = false;
                    return;
                }
            } catch (exception) {
                if (version !== requestVersion) return;
                availability.value = 'error';
                availabilityMessage.value = exception instanceof Error ? exception.message : 'Availability could not be checked.';
                quoting.value = false;
                return;
            }
        }
    } else {
        availability.value = 'idle';
    }

    if (previewMode) {
        quoting.value = false;
        return;
    }

    quoting.value = true;
    try {
        const response = await fetch('/api/v1/cart/calculate', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({
                currency: state.currency,
                items: items.value,
                package_slug: state.config.packageSlug,
                addon_ids: state.config.addonIds,
                artist_id: state.config.artistId,
                artist_service: state.config.artistService,
                delivery: { date: state.config.deliveryDate },
            }),
        });
        const result = await response.json() as {
            currency: Currency;
            subtotal: number;
            package_fee: number;
            artist_fee: number;
            addons_fee: number;
            delivery_fee: number;
            total: number;
            message?: string;
            errors?: Record<string, string[]>;
        };
        if (version !== requestVersion) return;
        if (!response.ok) throw new Error(errorMessage(result));
        serverQuote.value = {
            currency: result.currency,
            subtotal: Number(result.subtotal),
            packageFee: Number(result.package_fee),
            artistFee: Number(result.artist_fee),
            addonsFee: Number(result.addons_fee),
            deliveryFee: Number(result.delivery_fee),
            total: Number(result.total),
        };
    } catch (exception) {
        if (version !== requestVersion) return;
        quoteError.value = exception instanceof Error ? exception.message : 'The exact total could not be calculated.';
    } finally {
        if (version === requestVersion) quoting.value = false;
    }
}

function scheduleRefresh(): void {
    if (timer) window.clearTimeout(timer);
    serverQuote.value = null;
    timer = window.setTimeout(() => void refresh(), 250);
}

watch(
    () => [state.config.packageSlug, state.config.addonIds, state.config.artistId, state.config.artistService, state.config.deliveryDate, state.currency, props.quoteItems, state.items],
    scheduleRefresh,
    { deep: true, immediate: true },
);

onBeforeUnmount(() => {
    requestVersion++;
    if (timer) window.clearTimeout(timer);
});

function validate(): boolean {
    const previousError = quoteError.value;
    quoteError.value = '';
    if (props.requirePackage && !selectedPackage.value) {
        quoteError.value = 'Please choose a surprise package.';
    } else if (selectedPackage.value?.requiresArtist && !selectedArtist.value) {
        quoteError.value = 'Please choose an artist for your surprise.';
    } else if (selectedArtist.value && !state.config.deliveryDate) {
        quoteError.value = 'Please choose your preferred surprise date.';
    } else if (selectedArtist.value && !selectedArtist.value.services.includes(state.config.artistService ?? '')) {
        quoteError.value = 'Please choose a service offered by this artist.';
    } else if (availability.value === 'unavailable') {
        quoteError.value = availabilityMessage.value || 'Please choose another surprise date.';
    } else if (availability.value === 'checking') {
        quoteError.value = 'Please wait for the live availability check.';
    } else if (availability.value === 'error') {
        quoteError.value = availabilityMessage.value || 'Live availability could not be verified. Please try again.';
    } else if (quoting.value) {
        quoteError.value = 'Please wait for the exact server total.';
    } else if (!previewMode && hasSelection.value && !serverQuote.value) {
        quoteError.value = previousError || 'Please wait for a successful server quote before continuing.';
    }
    return !quoteError.value;
}

function continueCheckout(): void {
    if (validate()) emit('checkout');
}

defineExpose({ validate });
</script>

<template>
    <section class="my-8 rounded-2xl border border-charcoal/10 bg-white p-5 sm:p-7" aria-labelledby="surprise-configurator-title" data-reveal>
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <div><p class="eyebrow">Make it unforgettable</p><h2 id="surprise-configurator-title" class="mt-2 font-display text-3xl text-emerald-dark">Configure the surprise</h2><p class="mt-2 text-sm leading-6 text-charcoal/55">Choose a package, personal extras, an artist, and a date. Your total is recalculated from current server prices.</p></div>
            <span class="shrink-0 rounded-full bg-cream px-3 py-1 text-xs font-bold text-emerald-dark">{{ state.currency }}</span>
        </div>

        <div class="mt-6"><h3 class="field-label">1. Surprise package</h3><div class="grid gap-3 sm:grid-cols-3"><button v-for="item in packages()" :key="item.id" type="button" class="rounded-xl border-2 p-4 text-left transition" :class="state.config.packageSlug === item.slug ? 'border-gold bg-gold/10' : 'border-charcoal/10 hover:border-gold/50'" @click="selectPackage(item.slug)"><span class="text-xs font-bold uppercase tracking-widest text-gold-dark">{{ item.tier }}</span><span class="mt-2 block font-display text-xl text-emerald-dark">{{ item.name }}</span><span class="mt-2 block text-sm font-semibold">{{ formatMoney(state.currency === 'USD' ? item.priceUsd : item.priceEtb, state.currency) }}</span><span class="mt-2 block text-[11px] leading-5 text-charcoal/50">{{ item.tagline }}</span></button></div><button v-if="!requirePackage" type="button" class="mt-3 text-xs font-semibold text-charcoal/55 underline underline-offset-4" @click="selectPackage(null)">Continue with gifts only — no surprise package</button></div>

        <div v-if="selectedPackage" class="mt-7 border-t border-charcoal/10 pt-6"><h3 class="field-label">2. Optional extras</h3><div v-if="availableAddons.length" class="grid gap-3 sm:grid-cols-2"><button v-for="addon in availableAddons" :key="addon.id" type="button" class="rounded-xl border p-4 text-left" :class="state.config.addonIds.includes(addon.id) ? 'border-gold bg-gold/10' : 'border-charcoal/10'" @click="toggleAddon(addon.id)"><span class="flex justify-between gap-3 text-sm font-bold text-emerald-dark"><span>{{ addon.name }}</span><span>{{ state.config.addonIds.includes(addon.id) ? '✓' : '+' }}</span></span><span class="mt-1 block text-xs leading-5 text-charcoal/50">{{ addon.description }}</span><span class="mt-2 block text-xs font-bold text-gold-dark">+ {{ formatMoney(state.currency === 'USD' ? addon.priceUsd : addon.priceEtb, state.currency) }}</span></button></div><p v-else class="text-sm text-charcoal/50">No optional extras are available for this tier.</p></div>

        <div v-if="selectedPackage?.requiresArtist" class="mt-7 border-t border-charcoal/10 pt-6"><h3 class="field-label">3. Artist and service</h3><div class="grid gap-3 sm:grid-cols-2"><button v-for="artist in availableArtists" :key="artist.id" type="button" class="flex items-center gap-3 rounded-xl border p-3 text-left" :class="state.config.artistId === artist.id ? 'border-gold bg-gold/10' : 'border-charcoal/10'" @click="selectArtist(artist.id)"><img :src="artist.avatar" :alt="artist.name" class="h-14 w-14 rounded-lg object-cover" /><span><span class="block text-sm font-bold text-emerald-dark">{{ artist.name }}</span><span class="mt-1 block text-xs text-charcoal/50">{{ formatMoney(state.currency === 'USD' ? artist.feeUsd : artist.feeEtb, state.currency) }}</span></span></button></div><label v-if="selectedArtist" class="field-label mt-4" for="configurator-artist-service">Available service</label><select v-if="selectedArtist" id="configurator-artist-service" v-model="state.config.artistService" class="field"><option v-for="service in selectedArtist.services" :key="service" :value="service">{{ service }}</option></select></div>

        <div v-if="selectedPackage || selectedArtist" class="mt-7 border-t border-charcoal/10 pt-6"><label class="field-label" for="configurator-date">Surprise date</label><input id="configurator-date" v-model="state.config.deliveryDate" type="date" :min="minDate" class="field max-w-sm" /><p v-if="availability === 'checking'" class="mt-2 text-xs text-charcoal/50" role="status">Checking live artist availability…</p><p v-else-if="availability === 'available'" class="mt-2 text-xs font-semibold text-emerald">✓ This artist is available on the selected date.</p><p v-else-if="availabilityMessage" class="field-error mt-2" role="alert">{{ availabilityMessage }}</p></div>

        <div class="mt-7 rounded-xl bg-cream/70 p-5"><div class="flex items-center justify-between gap-3"><h3 class="font-display text-xl text-emerald-dark">Live order total</h3><span v-if="quoting" class="text-xs text-charcoal/50" role="status">Updating exact total…</span><span v-else-if="serverQuote" class="text-xs font-semibold text-emerald">Server calculated</span><span v-else class="text-xs font-semibold text-gold-dark">Estimated — server quote required</span></div><dl class="mt-4 space-y-2 text-sm"><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Gifts</dt><dd>{{ money(displayQuote.subtotal) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Package</dt><dd>{{ money(displayQuote.packageFee) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Artist</dt><dd>{{ money(displayQuote.artistFee) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Add-ons</dt><dd>{{ money(displayQuote.addonsFee) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Delivery</dt><dd>{{ money(displayQuote.deliveryFee) }}</dd></div><div class="flex justify-between gap-4 border-t border-charcoal/10 pt-3 text-base font-bold text-emerald-dark"><dt>Total</dt><dd>{{ money(displayQuote.total) }}</dd></div></dl><p v-if="quoteError" class="field-error mt-4" role="alert">{{ quoteError }}</p><button v-if="checkoutAction" type="button" class="btn-gold mt-5 w-full" :disabled="quoting || availability === 'checking'" @click="continueCheckout">Continue to Checkout →</button><slot /></div>
    </section>
</template>

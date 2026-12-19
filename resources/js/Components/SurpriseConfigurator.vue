<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Check, Gift, Minus, Plus, X } from 'lucide-vue-next';
import { addons, artists, packages, products } from '@/Lib/data';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect, { type SelectOption } from '@/Components/UI/AppSelect.vue';
import AppDatePicker from '@/Components/UI/AppDatePicker.vue';
import ClearBagButton from '@/Components/UI/ClearBagButton.vue';
import { previewMode } from '@/Lib/environment';
import { formatMoney, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { applyPackageSelection } from '@/Lib/selection';
import { useShop } from '@/Stores/useShop';
import type { Addon, Artist, CartQuoteItem, CartTotals, Currency, Product, SurprisePackage } from '@/Types';

const props = withDefaults(defineProps<{
    quoteItems?: CartQuoteItem[];
    requirePackage?: boolean;
    checkoutAction?: boolean;
    giftPicker?: boolean;
    catalogProducts?: Product[];
    catalogPackages?: SurprisePackage[];
    catalogAddons?: Addon[];
    catalogArtists?: Artist[];
    occasionSlug?: string | null;
    occasionName?: string;
}>(), {
    quoteItems: undefined,
    requirePackage: false,
    checkoutAction: false,
    giftPicker: true,
    catalogProducts: undefined,
    catalogPackages: undefined,
    catalogAddons: undefined,
    catalogArtists: undefined,
    occasionSlug: null,
    occasionName: '',
});
const emit = defineEmits<{ checkout: [] }>();

const { state, selectionCount, subtotal, deliveryFee, addItem, removeItem } = useShop();
const productCatalog = computed(() => props.catalogProducts ?? products());
const packageCatalog = computed(() => props.catalogPackages ?? packages());
const addonCatalog = computed(() => props.catalogAddons ?? addons());
const artistCatalog = computed(() => props.catalogArtists ?? artists());
const giftSearch = ref('');
const giftCategory = ref('all');
const giftError = ref('');
const giftNotice = ref('');
const giftOptions = reactive<Record<number, Record<string, number>>>({});
const giftQuantities = reactive<Record<number, number>>({});
const availableProducts = computed(() => productCatalog.value.filter((product) => product.stock > 0));
const categoryOptions = computed<SelectOption[]>(() => [
    { label: 'All gift categories', value: 'all' },
    ...[...new Set(availableProducts.value.map((product) => product.category))].map((category) => ({ label: category, value: category })),
]);
const filteredProducts = computed(() => availableProducts.value.filter((product) => {
    const matchesCategory = giftCategory.value === 'all' || product.category === giftCategory.value;
    const search = giftSearch.value.trim().toLowerCase();
    return matchesCategory && (!search || `${product.name} ${product.shortDescription} ${product.category}`.toLowerCase().includes(search));
}));
const serverQuote = ref<CartTotals | null>(null);
const quoting = ref(false);
const quoteError = ref('');
const availability = ref<'idle' | 'checking' | 'available' | 'unavailable' | 'error'>('idle');
const availabilityMessage = ref('');
let timer: number | undefined;
let requestVersion = 0;

// Saved lines resolve against the full catalogs so they remain visible and
// correctly estimated on every page. Only destination options and switching
// cleanup are curated; a context mismatch blocks quoting and checkout.
const selectedPackage = computed(() => packages().find((item) => item.slug === state.config.packageSlug) ?? null);
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId) ?? null);
const selectedAddons = computed(() => addons().filter((item) => state.config.addonIds.includes(item.id)));
const availableAddons = computed(() => selectedPackage.value
    ? addonCatalog.value.filter((item) => item.applicableTiers.includes(selectedPackage.value!.tier))
    : []);
const availableArtists = computed(() => artistCatalog.value.filter((artist) => artist.available));
const contextMismatch = computed(() => Boolean(
    (state.config.packageSlug || state.config.artistId || state.config.addonIds.length)
    && (state.config.occasionSlug ?? null) !== (props.occasionSlug ?? null),
));
const contextMessage = computed(() => props.occasionSlug
    ? `Your saved surprise services are from another collection. Choose a ${props.occasionName || 'occasion'} package below to switch; your gifts and delivery details will stay in the bag.`
    : 'Your saved surprise services belong to an occasion collection. Choose a package below to switch to the full catalog; your gifts and delivery details will stay in the bag.');
const minDate = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
const items = computed<CartQuoteItem[]>(() => props.quoteItems ?? state.items.map((item) => ({
    product_id: item.product.id,
    quantity: item.quantity,
    options: item.selectedOptions,
})));
const hasSelection = computed(() => items.value.length > 0 || !!state.config.packageSlug);

const clientQuote = computed<CartTotals>(() => {
    const giftSubtotal = props.quoteItems
        ? items.value.reduce((sum, item) => {
            const product = productCatalog.value.find((candidate) => candidate.id === item.product_id);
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

function defaultOptions(productId: number): Record<string, number> {
    const product = productCatalog.value.find((item) => item.id === productId);
    const options = giftOptions[productId] ?? (giftOptions[productId] = {});
    product?.attributes.forEach((attribute) => {
        if (attribute.required && !options[attribute.id] && attribute.options[0]) options[attribute.id] = attribute.options[0].id;
    });
    return options;
}

function remainingStock(productId: number): number {
    const product = productCatalog.value.find((item) => item.id === productId);
    if (!product) return 0;
    const inBag = state.items.filter((item) => item.product.id === productId).reduce((sum, item) => sum + item.quantity, 0);
    return Math.max(0, Math.floor(product.stock) - inBag);
}

function addGift(productId: number): void {
    const product = productCatalog.value.find((item) => item.id === productId);
    if (!product) return;
    giftError.value = '';
    giftNotice.value = '';
    const options = defaultOptions(productId);
    const missing = product.attributes.find((attribute) => attribute.required && !options[attribute.id]);
    if (missing) { giftError.value = `Choose ${missing.name.toLowerCase()} for ${product.name}.`; return; }
    const requested = Math.max(1, Math.floor(giftQuantities[productId] ?? 1));
    const remaining = remainingStock(productId);
    const added = addItem(product, requested, { ...options });
    if (!added) { giftError.value = `No additional stock is available for ${product.name}. Review its quantity in the gift bag.`; return; }
    giftQuantities[productId] = 1;
    if (added < requested) giftError.value = `Only ${remaining} additional unit${remaining === 1 ? ' was' : 's were'} available; ${added} × ${product.name} ${added === 1 ? 'was' : 'were'} added.`;
    else giftNotice.value = `${added} × ${product.name} added to your selection.`;
    state.cartOpen = false;
}

function selectPackage(slug: string | null): void {
    const applied = applyPackageSelection(state.config, slug, props.occasionSlug ?? null, {
        packages: packageCatalog.value,
        addons: addonCatalog.value,
        artists: artistCatalog.value,
    });
    if (!applied) return;
    quoteError.value = '';
}

function toggleAddon(id: number): void {
    state.config.addonIds = state.config.addonIds.includes(id)
        ? state.config.addonIds.filter((item) => item !== id)
        : [...state.config.addonIds, id];
}

function selectArtist(id: number): void {
    state.config.artistId = id;
    const artist = artistCatalog.value.find((item) => item.id === id);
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
    if (contextMismatch.value) {
        availability.value = 'idle';
        quoteError.value = contextMessage.value;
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
                occasion_slug: state.config.occasionSlug,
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
    () => [state.config.packageSlug, state.config.occasionSlug, state.config.addonIds, state.config.artistId, state.config.artistService, state.config.deliveryDate, state.currency, props.occasionSlug, props.quoteItems, state.items],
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
    if (contextMismatch.value) {
        quoteError.value = contextMessage.value;
    } else if (props.requirePackage && !selectedPackage.value) {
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
            <div><p class="eyebrow">{{ occasionName ? `${occasionName} collection` : 'Make it unforgettable' }}</p><h2 id="surprise-configurator-title" class="mt-2 font-display text-3xl text-emerald-dark">{{ occasionName ? `Configure your ${occasionName} surprise` : 'Configure the surprise' }}</h2><p class="mt-2 text-sm leading-6 text-charcoal/55">{{ occasionName ? 'Choose only the packages, extras, and artists curated for this occasion. Your total uses current server prices.' : 'Choose a package, personal extras, an artist, and a date. Your total is recalculated from current server prices.' }}</p></div>
            <span class="shrink-0 rounded-full bg-cream px-3 py-1 text-xs font-bold text-emerald-dark">{{ state.currency }}</span>
        </div>
        <div v-if="contextMismatch" class="mt-5 rounded-xl border border-gold/40 bg-gold/10 p-4" role="alert"><p class="text-sm font-bold text-emerald-dark">Review your saved services</p><p class="mt-1 text-xs leading-5 text-charcoal/60">{{ contextMessage }}</p><button type="button" class="mt-3 text-xs font-bold text-gold-dark underline underline-offset-4" @click="state.cartOpen = true">Review current bag</button></div>

        <div class="mt-6"><h3 class="field-label">1. Surprise package</h3><div v-if="packageCatalog.length" class="grid gap-3 sm:grid-cols-3"><button v-for="item in packageCatalog" :key="item.id" type="button" class="rounded-xl border-2 p-4 text-left transition" :class="state.config.packageSlug === item.slug ? 'border-gold bg-gold/10' : 'border-charcoal/10 hover:border-gold/50'" @click="selectPackage(item.slug)"><span class="text-xs font-bold uppercase tracking-widest text-gold-dark">{{ item.tier }}</span><span class="mt-2 block font-display text-xl text-emerald-dark">{{ item.name }}</span><span class="mt-2 block text-sm font-semibold">{{ formatMoney(state.currency === 'USD' ? item.priceUsd : item.priceEtb, state.currency) }}</span><span class="mt-2 block text-[11px] leading-5 text-charcoal/50">{{ item.tagline }}</span></button></div><p v-else class="rounded-xl bg-cream/60 p-4 text-sm text-charcoal/55">No surprise packages are currently curated for this collection. You can still choose a gift only.</p><button v-if="!requirePackage" type="button" class="mt-3 text-xs font-semibold text-charcoal/55 underline underline-offset-4" @click="selectPackage(null)">Continue with gifts only — no surprise package</button></div>

        <div v-if="giftPicker" class="mt-7 border-t border-charcoal/10 pt-6"><div class="mb-4 flex flex-col justify-between gap-3 sm:flex-row sm:items-end"><div><h3 class="field-label mb-0"><Gift class="mr-1 inline h-4 w-4 text-gold-dark" /> 2. Choose individual gifts <span class="font-normal normal-case tracking-normal text-charcoal/40">(optional)</span></h3><p class="mt-1 text-xs leading-5 text-charcoal/50">Add gifts with this package, or combine them with package add-ons below. Each gift and its options appears separately at checkout.</p></div><span class="shrink-0 rounded-full bg-cream px-3 py-1.5 text-xs font-bold text-emerald-dark">{{ state.items.length }} gift line{{ state.items.length === 1 ? '' : 's' }}</span></div>
            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px]"><label><span class="sr-only">Search individual gifts</span><input v-model="giftSearch" type="search" class="field" placeholder="Search gifts, flowers, boxes…" /></label><AppSelect v-model="giftCategory" :options="categoryOptions" :searchable="false" aria-label="Filter gifts by category" /></div>
            <div v-if="filteredProducts.length" class="mt-4 grid max-h-[30rem] gap-3 overflow-y-auto pr-1 sm:grid-cols-2"><article v-for="product in filteredProducts" :key="product.id" class="rounded-xl border border-charcoal/10 bg-white p-3 transition hover:border-gold/50"><div class="flex gap-3"><img :src="product.image" :alt="product.name" class="h-20 w-20 shrink-0 rounded-lg object-cover" /><div class="min-w-0 flex-1"><h4 class="text-sm font-bold text-emerald-dark">{{ product.name }}</h4><p class="mt-0.5 text-[10px] uppercase tracking-wider text-charcoal/40">{{ product.category }} · {{ remainingStock(product.id) }} remaining · {{ product.stock }} total</p><p class="mt-1 text-sm font-bold text-gold-dark">{{ formatMoney(state.currency === 'USD' ? product.priceUsd : product.priceEtb, state.currency) }}</p></div></div>
                <div v-for="attribute in product.attributes" :key="attribute.id" class="mt-3"><label class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-charcoal/50" :for="`gift-${product.id}-${attribute.id}`">{{ attribute.name }} <span v-if="attribute.required" class="text-gold-dark">*</span></label><AppSelect :id="`gift-${product.id}-${attribute.id}`" v-model="defaultOptions(product.id)[attribute.id]" :options="attribute.options.map((option) => ({ label: `${option.label}${option.extraPriceEtb || option.extraPriceUsd ? ` (+${formatMoney(state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb, state.currency)})` : ''}`, value: option.id }))" :searchable="false" :placeholder="`Choose ${attribute.name.toLowerCase()}`" /></div>
                <div class="mt-3 flex items-center justify-between gap-2"><div class="flex h-9 items-center rounded-lg border border-charcoal/15"><button type="button" class="px-3 text-charcoal/55 disabled:opacity-30" :disabled="(giftQuantities[product.id] ?? 1) <= 1" aria-label="Decrease gift quantity" @click="giftQuantities[product.id] = Math.max(1, (giftQuantities[product.id] ?? 1) - 1)"><Minus class="h-3.5 w-3.5" /></button><span class="w-7 text-center text-xs font-bold">{{ giftQuantities[product.id] ?? 1 }}</span><button type="button" class="px-3 text-charcoal/55 disabled:opacity-30" :disabled="(giftQuantities[product.id] ?? 1) >= remainingStock(product.id)" aria-label="Increase gift quantity" @click="giftQuantities[product.id] = Math.min(remainingStock(product.id), (giftQuantities[product.id] ?? 1) + 1)"><Plus class="h-3.5 w-3.5" /></button></div><button type="button" class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-emerald px-3 text-xs font-bold text-white transition hover:bg-emerald-dark disabled:cursor-not-allowed disabled:opacity-40" :disabled="remainingStock(product.id) < 1" @click="addGift(product.id)"><Plus class="h-4 w-4" /> Add gift</button></div></article></div>
            <p v-else class="rounded-xl bg-cream/60 p-5 text-center text-sm text-charcoal/50">No in-stock gifts match this search. Clear the filters to see the collection.</p>
            <p v-if="giftError" class="field-error mt-3" role="alert">{{ giftError }}</p><p v-if="giftNotice" class="mt-3 flex items-center gap-2 rounded-lg bg-emerald/10 px-3 py-2 text-xs font-semibold text-emerald" role="status"><Check class="h-4 w-4" />{{ giftNotice }}</p>
            <div v-if="state.items.length" class="mt-4 rounded-xl border border-charcoal/10"><div v-for="item in state.items" :key="item.key" class="flex items-center gap-3 border-b border-charcoal/10 p-3 last:border-0"><img :src="item.product.image" alt="" class="h-10 w-10 rounded-lg object-cover" /><div class="min-w-0 flex-1"><p class="truncate text-xs font-bold text-emerald-dark">{{ item.quantity }} × {{ item.product.name }}</p></div><button type="button" class="icon-btn" :aria-label="`Remove ${item.product.name}`" @click="removeItem(item.key)"><X class="h-4 w-4" /></button></div></div>
        </div>

        <div v-if="selectedPackage" class="mt-7 border-t border-charcoal/10 pt-6"><h3 class="field-label">{{ giftPicker ? 3 : 2 }}. Package add-ons</h3><div v-if="availableAddons.length" class="grid gap-3 sm:grid-cols-2"><button v-for="addon in availableAddons" :key="addon.id" type="button" class="rounded-xl border p-4 text-left" :class="state.config.addonIds.includes(addon.id) ? 'border-gold bg-gold/10' : 'border-charcoal/10'" @click="toggleAddon(addon.id)"><span class="flex justify-between gap-3 text-sm font-bold text-emerald-dark"><span>{{ addon.name }}</span><span>{{ state.config.addonIds.includes(addon.id) ? '✓' : '+' }}</span></span><span class="mt-1 block text-xs leading-5 text-charcoal/50">{{ addon.description }}</span><span class="mt-2 block text-xs font-bold text-gold-dark">+ {{ formatMoney(state.currency === 'USD' ? addon.priceUsd : addon.priceEtb, state.currency) }}</span></button></div><p v-else class="text-sm text-charcoal/50">No optional extras are available for this tier.</p></div>

        <div v-if="selectedPackage?.requiresArtist" class="mt-7 border-t border-charcoal/10 pt-6"><h3 class="field-label">{{ giftPicker ? 4 : 3 }}. Artist and service</h3><div class="grid gap-3 sm:grid-cols-2"><button v-for="artist in availableArtists" :key="artist.id" type="button" class="flex items-center gap-3 rounded-xl border p-3 text-left" :class="state.config.artistId === artist.id ? 'border-gold bg-gold/10' : 'border-charcoal/10'" @click="selectArtist(artist.id)"><img :src="artist.avatar" :alt="artist.name" class="h-14 w-14 rounded-lg object-cover" /><span><span class="block text-sm font-bold text-emerald-dark">{{ artist.name }}</span><span class="mt-1 block text-xs text-charcoal/50">{{ formatMoney(state.currency === 'USD' ? artist.feeUsd : artist.feeEtb, state.currency) }}</span></span></button></div><FormField v-if="selectedArtist" label="Available service" for="configurator-artist-service" required class="mt-4"><AppSelect id="configurator-artist-service" v-model="state.config.artistService" :options="selectedArtist.services" :searchable="false" /></FormField></div>

        <div v-if="selectedPackage || selectedArtist" class="mt-7 border-t border-charcoal/10 pt-6"><FormField :label="`${giftPicker ? 5 : 4}. Surprise date`" for="configurator-date" required class="max-w-sm"><AppDatePicker id="configurator-date" v-model="state.config.deliveryDate" :min-date="minDate" :disabled-dates="selectedArtist?.unavailableDates ?? []" /></FormField><p v-if="availability === 'checking'" class="mt-2 text-xs text-charcoal/50" role="status">Checking live artist availability…</p><p v-else-if="availability === 'available'" class="mt-2 text-xs font-semibold text-emerald">✓ This artist is available on the selected date.</p><p v-else-if="availabilityMessage" class="field-error mt-2" role="alert">{{ availabilityMessage }}</p></div>

        <div class="mt-7 rounded-xl bg-cream/70 p-5">
            <div class="flex items-center justify-between gap-3"><h3 class="font-display text-xl text-emerald-dark">Current selection total</h3><span v-if="quoting" class="text-xs text-charcoal/50" role="status">Updating exact total…</span><span v-else-if="serverQuote" class="text-xs font-semibold text-emerald">Server calculated</span><span v-else class="text-xs font-semibold text-gold-dark">Estimated — server quote required</span></div>
            <p class="mt-1 text-xs leading-5 text-charcoal/50">All selected gifts, package, artist, add-ons, and delivery—not the price of one gift alone.</p>
            <dl class="mt-4 space-y-2 text-sm"><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Gifts</dt><dd>{{ money(displayQuote.subtotal) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Package</dt><dd>{{ money(displayQuote.packageFee) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Artist</dt><dd>{{ money(displayQuote.artistFee) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Add-ons</dt><dd>{{ money(displayQuote.addonsFee) }}</dd></div><div class="flex justify-between gap-4"><dt class="text-charcoal/55">Delivery</dt><dd>{{ money(displayQuote.deliveryFee) }}</dd></div><div class="flex justify-between gap-4 border-t border-charcoal/10 pt-3 text-base font-bold text-emerald-dark"><dt>Selection total</dt><dd>{{ money(displayQuote.total) }}</dd></div></dl>
            <p v-if="quoteError && !contextMismatch" class="field-error mt-4" role="alert">{{ quoteError }}</p>
            <button v-if="checkoutAction" type="button" class="btn-gold mt-5 w-full" :disabled="quoting || availability === 'checking'" @click="continueCheckout">Continue to Checkout →</button>
            <ClearBagButton v-if="selectionCount" class="mt-4" />
            <slot />
        </div>
    </section>
</template>

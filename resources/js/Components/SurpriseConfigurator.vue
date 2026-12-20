<script setup lang="ts">
import IconLabel from '@/Components/UI/IconLabel.vue';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { CalendarDays, Check, ChevronDown, ChevronLeft, ChevronRight, Gift, Minus, PackageOpen, Plus, ShieldCheck, UserRound, X } from 'lucide-vue-next';
import {
    addons, artists, artistServiceOptions, localizedProduct, packages, productSearchText, products,
} from '@/Lib/data';
import { t, type TranslationReplacement } from '@/Lib/i18n';
import { serverMessage } from '@/Lib/serverMessages';
import FormField from '@/Components/UI/FormField.vue';
import AppSelect, { type SelectOption } from '@/Components/UI/AppSelect.vue';
import AppDatePicker from '@/Components/UI/AppDatePicker.vue';
import ClearBagButton from '@/Components/UI/ClearBagButton.vue';
import { previewMode } from '@/Lib/environment';
import { formatMoney, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { applyPackageSelection } from '@/Lib/selection';
import { useShop } from '@/Stores/useShop';
import type { Addon, Artist, CartQuoteItem, CartTotals, Currency, Product, ProductAttributeOption, SurprisePackage } from '@/Types';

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
const giftSort = ref('popular');
const giftError = ref('');
const giftNotice = ref('');
const giftErrorReplacements = ref<Record<string, TranslationReplacement>>({});
const giftNoticeReplacements = ref<Record<string, TranslationReplacement>>({});
const giftOptions = reactive<Record<number, Record<string, number>>>({});
const giftQuantities = reactive<Record<number, number>>({});
interface GiftRailState {
    overflow: boolean;
    backward: boolean;
    forward: boolean;
}
const giftRailOverflow = reactive<Record<string, GiftRailState>>({});
const giftRailElements = new Map<string, HTMLElement>();
const giftRailRefHandlers = new Map<string, (element: unknown) => void>();
let giftRailObserver: ResizeObserver | undefined;
const availableProducts = computed(() => productCatalog.value.filter((product) => product.stock > 0));
const categoryOptions = computed<SelectOption[]>(() => [
    { label: 'All gift categories', value: 'all' },
    ...[...new Map(availableProducts.value.map((product) => [product.categorySlug, product.category])).entries()]
        .map(([value, label]) => ({ label, value })),
]);
const giftSortOptions = [
    { label: 'Popularity', value: 'popular' },
    { label: 'Price: low to high', value: 'price-low' },
    { label: 'Price: high to low', value: 'price-high' },
    { label: 'Highest rated', value: 'rating' },
];
const filteredProducts = computed(() => {
    const search = giftSearch.value.trim().toLowerCase();
    return availableProducts.value.filter((product) => {
        const matchesCategory = giftCategory.value === 'all' || product.categorySlug === giftCategory.value;
        return matchesCategory && (!search || `${productSearchText(product)} ${product.shortDescription}`.toLowerCase().includes(search));
    }).sort((a, b) => {
        if (giftSort.value === 'price-low') return productPrice(a, state.currency) - productPrice(b, state.currency);
        if (giftSort.value === 'price-high') return productPrice(b, state.currency) - productPrice(a, state.currency);
        if (giftSort.value === 'rating') return b.rating - a.rating || b.reviews - a.reviews;
        return b.reviews - a.reviews || b.rating - a.rating || a.id - b.id;
    });
});
const displayItems = computed(() => state.items.map((item) => ({ ...item, product: localizedProduct(item.product) })));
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
    ? 'Your saved surprise services are from another collection. Choose a {occasion} package below to switch; your gifts and delivery details will stay in the bag.'
    : 'Your saved surprise services belong to an occasion collection. Choose a package below to switch to the full catalog; your gifts and delivery details will stay in the bag.');
const contextReplacements: Record<string, TranslationReplacement> = {
    occasion: () => props.occasionName || t('occasion'),
};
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

function giftRailKey(productId: number, attributeId: number): string {
    return `${productId}:${attributeId}`;
}

function updateGiftRailOverflow(key: string): void {
    const rail = giftRailElements.get(key);
    if (!rail) {
        delete giftRailOverflow[key];
        return;
    }
    const maximum = Math.max(0, rail.scrollWidth - rail.clientWidth);
    const next = {
        overflow: maximum > 1,
        backward: rail.scrollLeft > 1,
        forward: rail.scrollLeft < maximum - 1,
    };
    const current = giftRailOverflow[key];
    if (current && current.overflow === next.overflow && current.backward === next.backward && current.forward === next.forward) return;
    giftRailOverflow[key] = next;
}

function unobserveGiftRail(rail: HTMLElement): void {
    giftRailObserver?.unobserve(rail);
    const track = rail.firstElementChild;
    if (track instanceof HTMLElement) giftRailObserver?.unobserve(track);
}

function observeGiftRail(rail: HTMLElement): void {
    giftRailObserver?.observe(rail);
    const track = rail.firstElementChild;
    if (track instanceof HTMLElement) giftRailObserver?.observe(track);
}

function setGiftRailRef(element: unknown, key: string): void {
    const previous = giftRailElements.get(key);
    if (previous === element) {
        updateGiftRailOverflow(key);
        return;
    }
    if (previous) unobserveGiftRail(previous);
    if (typeof HTMLElement !== 'undefined' && element instanceof HTMLElement) {
        giftRailElements.set(key, element);
        observeGiftRail(element);
        updateGiftRailOverflow(key);
    } else {
        giftRailElements.delete(key);
        delete giftRailOverflow[key];
    }
}

function giftRailRef(key: string): (element: unknown) => void {
    const existing = giftRailRefHandlers.get(key);
    if (existing) return existing;
    const handler = (element: unknown) => setGiftRailRef(element, key);
    giftRailRefHandlers.set(key, handler);
    return handler;
}

function scrollGiftOptions(key: string, direction: -1 | 1): void {
    const rail = giftRailElements.get(key);
    if (!rail) return;
    const maximum = Math.max(0, rail.scrollWidth - rail.clientWidth);
    const distance = Math.max(120, rail.clientWidth * 0.8);
    rail.scrollLeft = Math.max(0, Math.min(maximum, rail.scrollLeft + direction * distance));
    updateGiftRailOverflow(key);
}

function selectGiftOption(productId: number, attributeId: number, optionId: number): void {
    defaultOptions(productId)[attributeId] = optionId;
    giftError.value = '';
    giftNotice.value = '';
    const key = giftRailKey(productId, attributeId);
    void nextTick(() => updateGiftRailOverflow(key));
}

function optionSurcharge(option: ProductAttributeOption): number {
    return state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb;
}

function hasOptionSurcharge(option: ProductAttributeOption): boolean {
    return Boolean(option.extraPriceEtb || option.extraPriceUsd);
}

function updateAllGiftRails(): void {
    giftRailElements.forEach((_, key) => updateGiftRailOverflow(key));
}

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined') {
        giftRailObserver = new ResizeObserver(updateAllGiftRails);
    }
    giftRailElements.forEach((rail) => observeGiftRail(rail));
    void nextTick(updateAllGiftRails);
});

watch([giftSearch, giftCategory, giftSort], () => {
    void nextTick(() => {
        giftRailElements.forEach((rail, key) => {
            rail.scrollLeft = 0;
            updateGiftRailOverflow(key);
        });
    });
});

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
    giftErrorReplacements.value = {};
    giftNoticeReplacements.value = {};
    const options = defaultOptions(productId);
    const missing = product.attributes.find((attribute) => attribute.required && !options[attribute.id]);
    if (missing) {
        const attributeId = missing.id;
        giftError.value = 'Choose {attribute} for {product}.';
        giftErrorReplacements.value = {
            attribute: () => (productCatalog.value.find((item) => item.id === productId)?.attributes.find((attribute) => attribute.id === attributeId)?.name ?? missing.name).toLowerCase(),
            product: () => productCatalog.value.find((item) => item.id === productId)?.name ?? product.name,
        };
        return;
    }
    const requested = Math.max(1, Math.floor(giftQuantities[productId] ?? 1));
    const remaining = remainingStock(productId);
    const added = addItem(product, requested, { ...options });
    if (!added) {
        giftError.value = 'No additional stock is available for {product}. Review its quantity in the gift bag.';
        giftErrorReplacements.value = { product: () => productCatalog.value.find((item) => item.id === productId)?.name ?? product.name };
        return;
    }
    giftQuantities[productId] = 1;
    if (added < requested) {
        giftError.value = remaining === 1
            ? 'Only {remaining} additional unit was available; {added} × {product} was added.'
            : 'Only {remaining} additional units were available; {added} × {product} were added.';
        giftErrorReplacements.value = { remaining, added, product: () => productCatalog.value.find((item) => item.id === productId)?.name ?? product.name };
    } else {
        giftNotice.value = '{added} × {product} added to your selection.';
        giftNoticeReplacements.value = { added, product: () => productCatalog.value.find((item) => item.id === productId)?.name ?? product.name };
    }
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
    giftRailObserver?.disconnect();
    giftRailElements.clear();
    giftRailRefHandlers.clear();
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
    <section class="configurator-shell" aria-labelledby="surprise-configurator-title" data-reveal>
        <header class="configurator-header">
            <div class="flex items-start gap-4">
                <span class="configurator-header__icon" aria-hidden="true"><PackageOpen class="h-6 w-6" :stroke-width="1.6" /></span>
                <div>
                    <p class="eyebrow">{{ occasionName ? t('{occasion} collection', { occasion: occasionName }) : t('Make it unforgettable') }}</p>
                    <h2 id="surprise-configurator-title" class="mt-2 font-display text-3xl leading-tight text-emerald-dark md:text-4xl">{{ occasionName ? t('Configure your {occasion} surprise', { occasion: occasionName }) : t('Configure the surprise') }}</h2>
                    <p class="mt-3 max-w-2xl text-sm leading-6 text-charcoal/60">{{ occasionName ? t('Choose only the packages, extras, and artists curated for this occasion. Your total uses current server prices.') : t('Choose a package, personal extras, an artist, and a date. Your total is recalculated from current server prices.') }}</p>
                </div>
            </div>
            <span class="shrink-0 rounded-full border border-gold/25 bg-gold/10 px-3 py-1.5 text-xs font-bold tracking-wider text-gold-dark">{{ state.currency }}</span>
        </header>

        <div v-if="contextMismatch" class="mt-6 rounded-xl border border-gold/40 bg-gold/10 p-4" role="alert">
            <p class="text-sm font-bold text-emerald-dark">{{ t("Review your saved services") }}</p>
            <p class="mt-1 text-xs leading-5 text-charcoal/60">{{ serverMessage(contextMessage, contextReplacements) }}</p>
            <button type="button" class="mt-3 text-xs font-bold text-gold-dark underline underline-offset-4" @click="state.cartOpen = true">{{ t("Review current bag") }}</button>
        </div>

        <div class="configurator-layout">
            <div class="min-w-0 space-y-5">
                <section class="configurator-panel" aria-labelledby="package-step-title">
                    <div class="configurator-section-heading">
                        <span class="configurator-step"><PackageOpen class="h-4 w-4" /></span>
                        <div><h3 id="package-step-title" class="configurator-section-title">{{ t("1. Surprise package") }}</h3><p class="configurator-section-description">{{ t("Choose your experience") }}</p></div>
                    </div>
                    <div v-if="packageCatalog.length" class="grid gap-3 md:grid-cols-3">
                        <button v-for="item in packageCatalog" :key="item.id" type="button" class="package-option" :class="state.config.packageSlug === item.slug ? 'package-option--selected' : ''" :aria-pressed="state.config.packageSlug === item.slug" @click="selectPackage(item.slug)">
                            <span class="flex items-center justify-between gap-2"><span class="text-[11px] font-bold uppercase tracking-widest text-gold-dark">{{ t(item.tier) }}</span><span class="package-option__check"><Check v-if="state.config.packageSlug === item.slug" class="h-3.5 w-3.5" /></span></span>
                            <span class="mt-3 block font-display text-xl text-emerald-dark">{{ item.name }}</span>
                            <span class="mt-2 block text-sm font-bold text-charcoal/75">{{ formatMoney(state.currency === 'USD' ? item.priceUsd : item.priceEtb, state.currency) }}</span>
                            <span class="mt-2 block text-[11px] leading-5 text-charcoal/55">{{ item.tagline }}</span>
                        </button>
                    </div>
                    <p v-else class="rounded-xl bg-cream/60 p-4 text-sm text-charcoal/55">{{ t("No surprise packages are currently curated for this collection. You can still choose a gift only.") }}</p>
                    <button v-if="!requirePackage" type="button" class="mt-4 text-xs font-semibold text-charcoal/60 underline underline-offset-4 hover:text-emerald-dark" @click="selectPackage(null)">{{ t("Continue with gifts only — no surprise package") }}</button>
                </section>

                <section v-if="giftPicker" class="configurator-panel" aria-labelledby="gifts-step-title">
                    <div class="configurator-section-heading configurator-section-heading--split">
                        <div class="flex items-start gap-3">
                            <span class="configurator-step"><Gift class="h-4 w-4" /></span>
                            <div><h3 id="gifts-step-title" class="configurator-section-title"><Gift class="mr-1.5 inline h-4 w-4 text-gold-dark" /> {{ t("2. Choose individual gifts") }} <span class="font-normal normal-case tracking-normal text-charcoal/40">{{ t("(optional)") }}</span></h3><p class="configurator-section-description">{{ t("Add gifts with this package, or combine them with package add-ons below. Each gift and its options appears separately at checkout.") }}</p></div>
                        </div>
                        <span class="shrink-0 rounded-full bg-cream px-3 py-1.5 text-xs font-bold text-emerald-dark">{{ state.items.length }} {{ t(state.items.length === 1 ? 'gift line' : 'gift lines') }}</span>
                    </div>
                    <div class="mt-4 grid gap-2 sm:grid-cols-[minmax(0,1fr)_220px]">
                        <label><span class="sr-only">{{ t("Search individual gifts") }}</span><input v-model="giftSearch" type="search" class="field" :placeholder="t('Search gifts, flowers, boxes…')" /></label>
                        <AppSelect v-model="giftCategory" :options="categoryOptions" :searchable="false" :aria-label="t('Filter gifts by category')" />
                    </div>

                    <div class="gift-list-toolbar mt-3">
                        <div class="flex min-w-0 items-baseline gap-2">
                            <h4 class="font-display text-xl font-semibold text-emerald-dark">{{ t("All Products") }}</h4>
                            <span class="shrink-0 text-xs text-charcoal/65">{{ t(filteredProducts.length === 1 ? '{count} item' : '{count} items', { count: filteredProducts.length }) }}</span>
                        </div>
                        <label class="gift-sort">
                            <span class="shrink-0 text-xs font-semibold text-charcoal/65">{{ t("Sort:") }}</span>
                            <span class="relative block min-w-0">
                                <select v-model="giftSort" class="gift-sort__select" :aria-label="t('Sort:')">
                                    <option v-for="option in giftSortOptions" :key="option.value" :value="option.value">{{ t(option.label) }}</option>
                                </select>
                                <ChevronDown class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-charcoal/50" aria-hidden="true" />
                            </span>
                        </label>
                    </div>

                    <div v-if="filteredProducts.length" class="gift-card-grid mt-2">
                        <article v-for="product in filteredProducts" :key="product.id" class="gift-card gift-editor" :data-product-id="product.id" :aria-labelledby="`gift-product-${product.id}-title`">
                            <div class="gift-card__media">
                                <img :src="product.image" :alt="product.name" class="gift-card__image" loading="lazy" />
                            </div>
                            <div class="gift-card__body">
                                <div class="gift-card__heading">
                                    <h4 :id="`gift-product-${product.id}-title`" class="gift-card__title">{{ product.name }}</h4>
                                    <p class="gift-card__price">{{ formatMoney(productPrice(product, state.currency), state.currency) }}</p>
                                </div>
                                <p class="gift-card__description">{{ product.shortDescription }}</p>
                                <p class="gift-card__stock">{{ product.category }} · {{ remainingStock(product.id) }} {{ t('remaining') }} · {{ product.stock }} {{ t('total') }}</p>

                                <div v-if="product.attributes.length" class="gift-card__options" role="group" :aria-label="t('Customize {name}', { name: product.name })">
                                    <div v-for="attribute in product.attributes" :key="attribute.id" class="gift-option-row">
                                        <span :id="`gift-${product.id}-${attribute.id}-label`" class="gift-option-row__label">
                                            {{ attribute.name }}
                                            <span v-if="attribute.required" class="text-gold-dark" aria-hidden="true">*</span>
                                            <span v-if="attribute.required" class="sr-only">({{ t('required') }})</span>
                                        </span>
                                        <div
                                            :ref="giftRailRef(giftRailKey(product.id, attribute.id))"
                                            class="gift-option-row__rail"
                                            role="group"
                                            :aria-labelledby="`gift-${product.id}-${attribute.id}-label`"
                                            @scroll.passive="updateGiftRailOverflow(giftRailKey(product.id, attribute.id))"
                                        >
                                            <div class="gift-option-row__track">
                                                <button
                                                    v-for="option in attribute.options"
                                                    :key="option.id"
                                                    type="button"
                                                    class="gift-option-chip"
                                                    :class="defaultOptions(product.id)[attribute.id] === option.id ? 'gift-option-chip--selected' : ''"
                                                    :aria-pressed="defaultOptions(product.id)[attribute.id] === option.id"
                                                    :data-option-id="option.id"
                                                    @click="selectGiftOption(product.id, attribute.id, option.id)"
                                                >
                                                    <span class="gift-option-chip__label">{{ option.label }}</span>
                                                    <span v-if="hasOptionSurcharge(option)" class="gift-option-chip__price">+{{ formatMoney(optionSurcharge(option), state.currency) }}</span>
                                                </button>
                                            </div>
                                        </div>
                                        <div v-if="giftRailOverflow[giftRailKey(product.id, attribute.id)]?.overflow" class="gift-option-row__scroll">
                                            <button
                                                type="button"
                                                class="gift-option-row__scroll-button"
                                                :disabled="!giftRailOverflow[giftRailKey(product.id, attribute.id)]?.backward"
                                                :aria-label="t('Scroll {attribute} options for {product} left', { attribute: attribute.name, product: product.name })"
                                                @click="scrollGiftOptions(giftRailKey(product.id, attribute.id), -1)"
                                            ><ChevronLeft class="h-4 w-4" aria-hidden="true" /></button>
                                            <button
                                                type="button"
                                                class="gift-option-row__scroll-button"
                                                :disabled="!giftRailOverflow[giftRailKey(product.id, attribute.id)]?.forward"
                                                :aria-label="t('Scroll {attribute} options for {product} right', { attribute: attribute.name, product: product.name })"
                                                @click="scrollGiftOptions(giftRailKey(product.id, attribute.id), 1)"
                                            ><ChevronRight class="h-4 w-4" aria-hidden="true" /></button>
                                        </div>
                                    </div>
                                </div>

                                <div class="gift-card__actions">
                                    <div class="gift-quantity" role="group" :aria-label="t('Quantity for {name}', { name: product.name })">
                                        <button type="button" :disabled="(giftQuantities[product.id] ?? 1) <= 1" :aria-label="t('Decrease {name} quantity', { name: product.name })" @click="giftQuantities[product.id] = Math.max(1, (giftQuantities[product.id] ?? 1) - 1)"><Minus class="h-4 w-4" aria-hidden="true" /></button>
                                        <output class="w-7 text-center text-sm font-bold" :aria-label="t('Quantity for {name}', { name: product.name })">{{ giftQuantities[product.id] ?? 1 }}</output>
                                        <button type="button" :disabled="(giftQuantities[product.id] ?? 1) >= remainingStock(product.id)" :aria-label="t('Increase {name} quantity', { name: product.name })" @click="giftQuantities[product.id] = Math.min(remainingStock(product.id), (giftQuantities[product.id] ?? 1) + 1)"><Plus class="h-4 w-4" aria-hidden="true" /></button>
                                    </div>
                                    <button type="button" class="gift-card__add" :disabled="remainingStock(product.id) < 1" :aria-describedby="`gift-product-${product.id}-title`" @click="addGift(product.id)"><Plus class="h-4 w-4 shrink-0" aria-hidden="true" />{{ t("Add to Bag") }}</button>
                                </div>
                            </div>
                        </article>
                    </div>
                    <p v-else class="mt-5 rounded-xl bg-cream/60 p-5 text-center text-sm text-charcoal/50">{{ t("No in-stock gifts match this search. Clear the filters to see the collection.") }}</p>
                    <p v-if="giftError" class="field-error mt-3" role="alert">{{ t(giftError, giftErrorReplacements) }}</p>
                    <p v-if="giftNotice" class="mt-3 flex items-center gap-2 rounded-lg bg-emerald/10 px-3 py-2 text-xs font-semibold text-emerald" role="status"><Check class="h-4 w-4" />{{ t(giftNotice, giftNoticeReplacements) }}</p>
                    <div v-if="state.items.length" class="mt-5 overflow-hidden rounded-xl border border-charcoal/10">
                        <div v-for="item in displayItems" :key="item.key" class="flex items-center gap-3 border-b border-charcoal/10 bg-white p-3 last:border-0"><img :src="item.product.image" alt="" class="h-10 w-10 rounded-lg object-cover" /><div class="min-w-0 flex-1"><p class="truncate text-xs font-bold text-emerald-dark">{{ item.quantity }} × {{ item.product.name }}</p></div><button type="button" class="icon-btn" :aria-label="t('Remove {name}', { name: item.product.name })" @click="removeItem(item.key)"><X class="h-4 w-4" /></button></div>
                    </div>
                </section>

                <section v-if="selectedPackage" class="configurator-panel" aria-labelledby="addons-step-title">
                    <div class="configurator-section-heading"><span class="configurator-step"><Plus class="h-4 w-4" /></span><div><h3 id="addons-step-title" class="configurator-section-title">{{ giftPicker ? 3 : 2 }}. {{ t('Package add-ons') }}</h3><p class="configurator-section-description">{{ t("Optional add-ons") }}</p></div></div>
                    <div v-if="availableAddons.length" class="mt-5 grid gap-3 sm:grid-cols-2">
                        <button v-for="addon in availableAddons" :key="addon.id" type="button" class="addon-option" :class="state.config.addonIds.includes(addon.id) ? 'addon-option--selected' : ''" :aria-pressed="state.config.addonIds.includes(addon.id)" @click="toggleAddon(addon.id)"><span class="flex justify-between gap-3 text-sm font-bold text-emerald-dark"><span>{{ addon.name }}</span><span class="addon-option__check"><Check v-if="state.config.addonIds.includes(addon.id)" class="h-3.5 w-3.5" /><Plus v-else class="h-3.5 w-3.5" /></span></span><span class="mt-2 block text-xs leading-5 text-charcoal/55">{{ addon.description }}</span><span class="mt-3 block text-xs font-bold text-gold-dark">+ {{ formatMoney(state.currency === 'USD' ? addon.priceUsd : addon.priceEtb, state.currency) }}</span></button>
                    </div>
                    <p v-else class="mt-5 text-sm text-charcoal/50">{{ t("No optional extras are available for this tier.") }}</p>
                </section>

                <section v-if="selectedPackage?.requiresArtist" class="configurator-panel" aria-labelledby="artist-step-title">
                    <div class="configurator-section-heading"><span class="configurator-step"><UserRound class="h-4 w-4" /></span><div><h3 id="artist-step-title" class="configurator-section-title">{{ giftPicker ? 4 : 3 }}. {{ t('Artist and service') }}</h3><p class="configurator-section-description">{{ t("Every artist is interviewed, verified, and coordinated by the Kima team.") }}</p></div></div>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <button v-for="artist in availableArtists" :key="artist.id" type="button" class="artist-option" :class="state.config.artistId === artist.id ? 'artist-option--selected' : ''" :aria-pressed="state.config.artistId === artist.id" @click="selectArtist(artist.id)"><img :src="artist.avatar" :alt="artist.name" class="h-14 w-14 rounded-xl object-cover" /><span class="min-w-0 flex-1"><span class="block text-sm font-bold text-emerald-dark">{{ artist.name }}</span><span class="mt-1 block text-xs text-charcoal/55">{{ formatMoney(state.currency === 'USD' ? artist.feeUsd : artist.feeEtb, state.currency) }}</span></span><Check v-if="state.config.artistId === artist.id" class="h-4 w-4 shrink-0 text-gold-dark" /></button>
                    </div>
                    <FormField v-if="selectedArtist" label="Available service" for="configurator-artist-service" required class="mt-5 max-w-md"><AppSelect id="configurator-artist-service" v-model="state.config.artistService" :options="artistServiceOptions(selectedArtist)" :searchable="false" /></FormField>
                </section>

                <section v-if="selectedPackage || selectedArtist" class="configurator-panel" aria-labelledby="date-step-title">
                    <div class="configurator-section-heading"><span class="configurator-step"><CalendarDays class="h-4 w-4" /></span><div><h3 id="date-step-title" class="configurator-section-title">{{ giftPicker ? 5 : 4 }}. {{ t('Surprise date') }}</h3><p class="configurator-section-description">{{ t("Preferred date") }}</p></div></div>
                    <div class="mt-5 max-w-sm"><FormField :label="t('Surprise date')" for="configurator-date" required><AppDatePicker id="configurator-date" v-model="state.config.deliveryDate" :min-date="minDate" :disabled-dates="selectedArtist?.unavailableDates ?? []" /></FormField><p v-if="availability === 'checking'" class="mt-2 text-xs text-charcoal/50" role="status">{{ t("Checking live artist availability…") }}</p><p v-else-if="availability === 'available'" class="mt-2 text-xs font-semibold text-emerald"><IconLabel :text='t("✓ This artist is available on the selected date.")' icon="check" /></p><p v-else-if="availabilityMessage" class="field-error mt-2" role="alert">{{ serverMessage(availabilityMessage) }}</p></div>
                </section>
            </div>

            <aside class="order-summary" aria-labelledby="selection-total-title">
                <div class="order-summary__top"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-gold"><ShieldCheck class="h-5 w-5" :stroke-width="1.7" /></span><div><h3 id="selection-total-title" class="font-display text-xl text-white">{{ t("Current selection total") }}</h3><p class="mt-1 text-[11px] text-ivory/55">{{ t("Includes every selected gift and service.") }}</p></div></div>
                <div class="p-5 sm:p-6 xl:p-5">
                    <div class="flex min-h-5 items-center justify-between gap-3"><span v-if="quoting" class="text-xs text-charcoal/50" role="status">{{ t("Updating exact total…") }}</span><span v-else-if="serverQuote" class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald"><span class="h-1.5 w-1.5 rounded-full bg-emerald" />{{ t("Server calculated") }}</span><span v-else class="text-xs font-semibold text-gold-dark">{{ t("Estimated — server quote required") }}</span><span class="text-[10px] font-bold tracking-wider text-charcoal/40">{{ state.currency }}</span></div>
                    <dl class="mt-5 space-y-3 text-sm"><div class="summary-line"><dt>{{ t("Gifts") }}</dt><dd>{{ money(displayQuote.subtotal) }}</dd></div><div class="summary-line"><dt>{{ t("Package") }}</dt><dd>{{ money(displayQuote.packageFee) }}</dd></div><div class="summary-line"><dt>{{ t("Artist") }}</dt><dd>{{ money(displayQuote.artistFee) }}</dd></div><div class="summary-line"><dt>{{ t("Add-ons") }}</dt><dd>{{ money(displayQuote.addonsFee) }}</dd></div><div class="summary-line"><dt>{{ t("Delivery") }}</dt><dd>{{ money(displayQuote.deliveryFee) }}</dd></div><div class="mt-4 flex items-end justify-between gap-4 border-t border-charcoal/10 pt-4 text-emerald-dark"><dt class="text-sm font-bold">{{ t("Selection total") }}</dt><dd class="font-display text-2xl font-bold">{{ money(displayQuote.total) }}</dd></div></dl>
                    <p class="mt-3 text-[11px] leading-5 text-charcoal/45">{{ t("All selected gifts, package, artist, add-ons, and delivery—not the price of one gift alone.") }}</p>
                    <p v-if="quoteError && !contextMismatch" class="field-error mt-4" role="alert">{{ serverMessage(quoteError, quoteError === contextMessage ? contextReplacements : {}) }}</p>
                    <button v-if="checkoutAction" type="button" class="btn-gold mt-5 w-full" :disabled="quoting || availability === 'checking'" @click="continueCheckout"><IconLabel :text='t("Continue to Checkout →")' icon="arrow-right" /></button>
                    <ClearBagButton v-if="selectionCount" class="mt-4" />
                    <slot />
                </div>
            </aside>
        </div>
    </section>
</template>

<style scoped>
@reference "../../css/app.css";

.configurator-shell {
    @apply my-8 overflow-clip rounded-3xl border border-charcoal/10 bg-white shadow-[0_20px_60px_rgba(25,53,43,0.08)];
}
.configurator-header {
    @apply relative flex flex-col justify-between gap-5 border-b border-charcoal/10 bg-[#fbfaf6] p-5 sm:flex-row sm:items-start sm:p-7;
}
.configurator-header::after {
    content: '';
    @apply absolute bottom-0 left-0 h-0.5 w-24 bg-gold;
}
.configurator-header__icon {
    @apply hidden h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-dark text-gold sm:flex;
}
.configurator-layout {
    @apply grid items-start gap-5 bg-[#f7f5ef] p-2 sm:p-5 xl:grid-cols-[minmax(0,1fr)_320px] xl:gap-6 xl:p-6;
}
.configurator-panel {
    @apply min-w-0 rounded-2xl border border-charcoal/10 bg-white p-3 shadow-[0_4px_18px_rgba(32,42,36,0.035)] sm:p-5;
}
.configurator-section-heading {
    @apply flex items-start gap-3;
}
.configurator-section-heading--split {
    @apply flex-col justify-between gap-3 sm:flex-row;
}
.configurator-step {
    @apply flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-dark font-display text-xs font-bold tracking-wider text-gold;
}
.configurator-section-title {
    @apply font-display text-lg font-semibold leading-7 text-emerald-dark;
}
.configurator-section-description {
    @apply mt-1 max-w-2xl text-xs leading-5 text-charcoal/50;
}
.package-option {
    @apply relative rounded-xl border border-charcoal/10 bg-white p-4 text-left transition duration-200 hover:-translate-y-0.5 hover:border-gold/50 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2;
}
.package-option--selected {
    @apply border-gold bg-gold/[0.07] shadow-[inset_0_0_0_1px_rgba(184,134,11,0.15)];
}
.package-option__check,
.addon-option__check {
    @apply flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-charcoal/15 text-gold-dark;
}
.package-option--selected .package-option__check,
.addon-option--selected .addon-option__check {
    @apply border-gold bg-gold text-emerald-dark;
}
.gift-list-toolbar {
    @apply flex flex-wrap items-center justify-between gap-2 border-b border-charcoal/10 pb-2;
}
.gift-sort {
    @apply flex min-w-0 items-center justify-end gap-2;
    flex: 1 1 15rem;
}
.gift-sort > span:last-child {
    @apply min-w-0;
    flex: 1 1 auto;
    max-width: 12rem;
}
.gift-sort__select {
    @apply h-10 w-full appearance-none rounded-lg border border-charcoal/15 bg-white py-0 pl-3 pr-9 text-xs font-semibold text-emerald-dark outline-none transition hover:border-charcoal/30 focus-visible:border-gold focus-visible:ring-2 focus-visible:ring-gold/30;
}
.gift-card-grid {
    @apply grid grid-cols-1 gap-2 md:grid-cols-2;
    align-items: stretch;
}
.gift-card {
    @apply flex min-w-0 flex-col overflow-hidden rounded-2xl border border-charcoal/10 bg-white shadow-[0_3px_14px_rgba(32,42,36,0.04)] transition duration-200 hover:border-charcoal/20 hover:shadow-[0_8px_24px_rgba(32,42,36,0.07)];
    container-type: inline-size;
}
.gift-card__media {
    @apply relative mx-3 mt-3 flex aspect-[16/10] items-center justify-center overflow-hidden rounded-xl bg-[#f4f2ed] sm:mx-4 sm:mt-4;
}
.gift-card__image {
    @apply h-full w-full object-cover transition duration-500;
}
.gift-card:hover .gift-card__image {
    transform: scale(1.025);
}
.gift-card__body {
    @apply flex min-w-0 flex-1 flex-col p-3 sm:p-4;
}
.gift-card__heading {
    @apply grid grid-cols-[minmax(0,1fr)_auto] items-start gap-2;
}
.gift-card__title {
    @apply min-w-0 font-sans text-base font-bold leading-6 text-emerald-dark sm:text-lg;
    overflow-wrap: anywhere;
}
.gift-card__price {
    @apply shrink-0 whitespace-nowrap font-sans text-base font-extrabold leading-6 text-[#1d1d1b] sm:text-lg;
}
.gift-card__description {
    @apply mt-1 line-clamp-1 text-xs leading-5 text-charcoal/65;
    min-height: 1.25rem;
}
.gift-card__stock {
    @apply mt-1 text-[10px] leading-4 text-charcoal/65;
}
.gift-card__options {
    @apply mt-2 space-y-0.5 border-t border-charcoal/[0.07] pt-2;
}
.gift-option-row {
    @apply grid min-w-0 items-center gap-1;
    grid-template-columns: auto minmax(0, 1fr) auto;
}
.gift-option-row__label {
    @apply flex max-w-28 items-center gap-1 text-xs font-semibold leading-4 text-charcoal/65;
    overflow-wrap: anywhere;
}
.gift-option-row__label::before {
    content: '';
    @apply h-[3px] w-[3px] shrink-0 rounded-full bg-charcoal/70;
}
.gift-option-row__rail {
    @apply min-w-0 overflow-x-auto overscroll-x-contain p-1;
    scrollbar-width: none;
    scroll-behavior: smooth;
    scroll-padding-inline: 0.25rem;
}
.gift-option-row__rail::-webkit-scrollbar {
    display: none;
}
.gift-option-row__track {
    @apply flex w-max items-center gap-0.5 px-0.5;
}
.gift-option-chip {
    @apply relative inline-flex min-h-8 shrink-0 items-center justify-center whitespace-nowrap rounded-[5px] border border-charcoal/15 bg-white px-2 pb-1 pt-0 text-[11px] font-medium leading-[14px] text-charcoal/70 transition hover:border-charcoal/35 hover:text-charcoal focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-1;
}
.gift-option-chip--selected {
    @apply border-[#1d1d1b] bg-[#1d1d1b] text-white shadow-sm hover:border-[#1d1d1b] hover:text-white;
}
.gift-option-chip__label {
    @apply block pt-[10px];
}
.gift-option-chip__price {
    @apply pointer-events-none absolute left-1/2 top-0.5 -translate-x-1/2 whitespace-nowrap text-[8px] font-semibold leading-[8px];
}
.gift-option-row__scroll {
    @apply flex shrink-0 items-center gap-0.5;
}
.gift-option-row__scroll-button {
    @apply flex h-8 w-8 items-center justify-center rounded-full border border-charcoal/10 bg-white text-charcoal/60 transition hover:border-charcoal/30 hover:bg-cream hover:text-emerald-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold disabled:cursor-default disabled:opacity-25 disabled:hover:border-charcoal/10 disabled:hover:bg-white;
}
.gift-card__actions {
    @apply mt-auto flex items-stretch gap-2 pt-2;
}
.gift-quantity {
    @apply flex h-11 items-center justify-between rounded-lg border border-charcoal/15 bg-white px-1 text-emerald-dark;
    flex: 0 0 7rem;
}
.gift-quantity button {
    @apply flex h-9 w-9 shrink-0 items-center justify-center rounded-md transition hover:bg-cream focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold disabled:cursor-not-allowed disabled:opacity-30;
}
.gift-card__add {
    @apply inline-flex h-11 min-w-0 flex-1 items-center justify-center gap-1.5 rounded-lg bg-[#1d1d1b] px-3 text-center text-sm font-bold leading-4 text-white shadow-sm transition hover:bg-emerald-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40;
}
@container (max-width: 21rem) {
    .gift-option-row {
        grid-template-columns: minmax(0, 1fr) auto;
    }
    .gift-option-row__label {
        grid-column: 1 / -1;
        max-width: none;
    }
}
@container (max-width: 18rem) {
    .gift-card__heading {
        grid-template-columns: minmax(0, 1fr);
        gap: 0.25rem;
    }
    .gift-card__actions {
        flex-wrap: wrap;
    }
    .gift-quantity,
    .gift-card__add {
        flex: 1 1 100%;
    }
}
.addon-option {
    @apply rounded-xl border border-charcoal/10 bg-white p-4 text-left transition hover:border-gold/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2;
}
.addon-option--selected,
.artist-option--selected {
    @apply border-gold bg-gold/[0.07];
}
.artist-option {
    @apply flex items-center gap-3 rounded-xl border border-charcoal/10 bg-white p-3 text-left transition hover:border-gold/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2;
}
.order-summary {
    @apply overflow-hidden rounded-2xl border border-charcoal/10 bg-white shadow-[0_10px_35px_rgba(25,53,43,0.08)] xl:sticky xl:top-24;
}
.order-summary__top {
    @apply flex items-center gap-3 bg-emerald-dark p-5;
}
.summary-line {
    @apply flex justify-between gap-4 text-charcoal/60;
}
.summary-line dd {
    @apply shrink-0 font-semibold text-charcoal/80;
}
@media (prefers-reduced-motion: reduce) {
    .package-option,
    .gift-card,
    .gift-card__image,
    .gift-option-chip,
    .gift-option-row__scroll-button {
        @apply transition-none;
    }
    .gift-card:hover .gift-card__image {
        transform: none;
    }
    .gift-option-row__rail {
        scroll-behavior: auto;
    }
}
</style>

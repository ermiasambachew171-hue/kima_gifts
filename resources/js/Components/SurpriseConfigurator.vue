<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { CalendarDays, Check, Gift, Minus, PackageOpen, Plus, ShieldCheck, UserRound, X } from 'lucide-vue-next';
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
const giftErrorReplacements = ref<Record<string, TranslationReplacement>>({});
const giftNoticeReplacements = ref<Record<string, TranslationReplacement>>({});
const giftOptions = reactive<Record<number, Record<string, number>>>({});
const giftQuantities = reactive<Record<number, number>>({});
const giftRailOverflow = reactive<Record<number, boolean>>({});
const giftRailElements = new Map<number, HTMLElement>();
let giftRailObserver: ResizeObserver | undefined;
const availableProducts = computed(() => productCatalog.value.filter((product) => product.stock > 0));
const categoryOptions = computed<SelectOption[]>(() => [
    { label: 'All gift categories', value: 'all' },
    ...[...new Map(availableProducts.value.map((product) => [product.categorySlug, product.category])).entries()]
        .map(([value, label]) => ({ label, value })),
]);
const filteredProducts = computed(() => availableProducts.value.filter((product) => {
    const matchesCategory = giftCategory.value === 'all' || product.categorySlug === giftCategory.value;
    const search = giftSearch.value.trim().toLowerCase();
    return matchesCategory && (!search || `${productSearchText(product)} ${product.shortDescription}`.toLowerCase().includes(search));
}));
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

function updateGiftRailOverflow(productId: number): void {
    const rail = giftRailElements.get(productId);
    if (rail) giftRailOverflow[productId] = rail.scrollWidth > rail.clientWidth + 1;
}

function setGiftRailRef(element: unknown, productId: number): void {
    const previous = giftRailElements.get(productId);
    if (previous === element) {
        updateGiftRailOverflow(productId);
        return;
    }
    if (previous) giftRailObserver?.unobserve(previous);
    if (typeof HTMLElement !== 'undefined' && element instanceof HTMLElement) {
        giftRailElements.set(productId, element);
        giftRailObserver?.observe(element);
        updateGiftRailOverflow(productId);
    } else {
        giftRailElements.delete(productId);
        delete giftRailOverflow[productId];
    }
}

onMounted(() => {
    if (typeof ResizeObserver !== 'undefined') {
        giftRailObserver = new ResizeObserver(() => {
            giftRailElements.forEach((_, productId) => updateGiftRailOverflow(productId));
        });
    }
    giftRailElements.forEach((rail, productId) => {
        giftRailObserver?.observe(rail);
        updateGiftRailOverflow(productId);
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
                    <div class="mt-5 grid gap-3 sm:grid-cols-[minmax(0,1fr)_220px]">
                        <label><span class="sr-only">{{ t("Search individual gifts") }}</span><input v-model="giftSearch" type="search" class="field" :placeholder="t('Search gifts, flowers, boxes…')" /></label>
                        <AppSelect v-model="giftCategory" :options="categoryOptions" :searchable="false" :aria-label="t('Filter gifts by category')" />
                    </div>

                    <div v-if="filteredProducts.length" class="gift-editor-list mt-5">
                        <article v-for="product in filteredProducts" :key="product.id" class="gift-editor">
                            <div class="gift-editor__summary">
                                <img :src="product.image" :alt="product.name" class="gift-editor__image h-14 w-14 shrink-0 rounded-xl object-cover ring-1 ring-charcoal/10" />
                                <div class="min-w-0 flex-1"><h4 class="text-sm font-bold leading-5 text-emerald-dark">{{ product.name }}</h4><p class="mt-1 text-[10px] font-semibold uppercase leading-4 tracking-wider text-charcoal/45">{{ product.category }} · {{ remainingStock(product.id) }} {{ t('remaining') }} · {{ product.stock }} {{ t('total') }}</p></div>
                                <p class="gift-editor__price shrink-0 text-sm font-bold text-gold-dark">{{ formatMoney(state.currency === 'USD' ? product.priceUsd : product.priceEtb, state.currency) }}</p>
                            </div>
                            <div :ref="(element) => setGiftRailRef(element, product.id)" class="gift-editor__controls" role="group" :aria-label="t('Customize {name}', { name: product.name })">
                                <div v-for="attribute in product.attributes" :key="attribute.id" class="gift-editor__attribute">
                                    <label class="gift-editor__label" :for="`gift-${product.id}-${attribute.id}`">{{ attribute.name }} <span v-if="attribute.required" class="text-gold-dark">*</span></label>
                                    <AppSelect :id="`gift-${product.id}-${attribute.id}`" v-model="defaultOptions(product.id)[attribute.id]" :options="attribute.options.map((option) => ({ label: `${option.label}${option.extraPriceEtb || option.extraPriceUsd ? ` (+${formatMoney(state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb, state.currency)})` : ''}`, value: option.id }))" :searchable="false" :placeholder="t('Choose {attribute}', { attribute: attribute.name.toLowerCase() })" />
                                </div>
                                <div class="gift-editor__quantity">
                                    <span class="gift-editor__label">{{ t("Quantity") }}</span>
                                    <div class="gift-quantity">
                                        <button type="button" :disabled="(giftQuantities[product.id] ?? 1) <= 1" :aria-label="t('Decrease gift quantity')" @click="giftQuantities[product.id] = Math.max(1, (giftQuantities[product.id] ?? 1) - 1)"><Minus class="h-3.5 w-3.5" /></button>
                                        <output class="w-7 text-center text-xs font-bold" :aria-label="t('Quantity')">{{ giftQuantities[product.id] ?? 1 }}</output>
                                        <button type="button" :disabled="(giftQuantities[product.id] ?? 1) >= remainingStock(product.id)" :aria-label="t('Increase gift quantity')" @click="giftQuantities[product.id] = Math.min(remainingStock(product.id), (giftQuantities[product.id] ?? 1) + 1)"><Plus class="h-3.5 w-3.5" /></button>
                                    </div>
                                </div>
                                <button type="button" class="gift-editor__add" :disabled="remainingStock(product.id) < 1" @click="addGift(product.id)"><Plus class="h-4 w-4 shrink-0" /> {{ t("Add gift") }}</button>
                            </div>
                            <p v-if="giftRailOverflow[product.id]" class="gift-editor__scroll-hint" aria-hidden="true">{{ t('Quantity') }} · {{ t('Add gift') }} <span>→</span></p>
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
                    <div class="mt-5 max-w-sm"><FormField :label="t('Surprise date')" for="configurator-date" required><AppDatePicker id="configurator-date" v-model="state.config.deliveryDate" :min-date="minDate" :disabled-dates="selectedArtist?.unavailableDates ?? []" /></FormField><p v-if="availability === 'checking'" class="mt-2 text-xs text-charcoal/50" role="status">{{ t("Checking live artist availability…") }}</p><p v-else-if="availability === 'available'" class="mt-2 text-xs font-semibold text-emerald">{{ t("✓ This artist is available on the selected date.") }}</p><p v-else-if="availabilityMessage" class="field-error mt-2" role="alert">{{ serverMessage(availabilityMessage) }}</p></div>
                </section>
            </div>

            <aside class="order-summary" aria-labelledby="selection-total-title">
                <div class="order-summary__top"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-gold"><ShieldCheck class="h-5 w-5" :stroke-width="1.7" /></span><div><h3 id="selection-total-title" class="font-display text-xl text-white">{{ t("Current selection total") }}</h3><p class="mt-1 text-[11px] text-ivory/55">{{ t("Includes every selected gift and service.") }}</p></div></div>
                <div class="p-5 sm:p-6 xl:p-5">
                    <div class="flex min-h-5 items-center justify-between gap-3"><span v-if="quoting" class="text-xs text-charcoal/50" role="status">{{ t("Updating exact total…") }}</span><span v-else-if="serverQuote" class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald"><span class="h-1.5 w-1.5 rounded-full bg-emerald" />{{ t("Server calculated") }}</span><span v-else class="text-xs font-semibold text-gold-dark">{{ t("Estimated — server quote required") }}</span><span class="text-[10px] font-bold tracking-wider text-charcoal/40">{{ state.currency }}</span></div>
                    <dl class="mt-5 space-y-3 text-sm"><div class="summary-line"><dt>{{ t("Gifts") }}</dt><dd>{{ money(displayQuote.subtotal) }}</dd></div><div class="summary-line"><dt>{{ t("Package") }}</dt><dd>{{ money(displayQuote.packageFee) }}</dd></div><div class="summary-line"><dt>{{ t("Artist") }}</dt><dd>{{ money(displayQuote.artistFee) }}</dd></div><div class="summary-line"><dt>{{ t("Add-ons") }}</dt><dd>{{ money(displayQuote.addonsFee) }}</dd></div><div class="summary-line"><dt>{{ t("Delivery") }}</dt><dd>{{ money(displayQuote.deliveryFee) }}</dd></div><div class="mt-4 flex items-end justify-between gap-4 border-t border-charcoal/10 pt-4 text-emerald-dark"><dt class="text-sm font-bold">{{ t("Selection total") }}</dt><dd class="font-display text-2xl font-bold">{{ money(displayQuote.total) }}</dd></div></dl>
                    <p class="mt-3 text-[11px] leading-5 text-charcoal/45">{{ t("All selected gifts, package, artist, add-ons, and delivery—not the price of one gift alone.") }}</p>
                    <p v-if="quoteError && !contextMismatch" class="field-error mt-4" role="alert">{{ serverMessage(quoteError, quoteError === contextMessage ? contextReplacements : {}) }}</p>
                    <button v-if="checkoutAction" type="button" class="btn-gold mt-5 w-full" :disabled="quoting || availability === 'checking'" @click="continueCheckout">{{ t("Continue to Checkout →") }}</button>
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
    @apply grid items-start gap-5 bg-[#f7f5ef] p-4 sm:p-5 xl:grid-cols-[minmax(0,1fr)_320px] xl:gap-6 xl:p-6;
}
.configurator-panel {
    @apply min-w-0 rounded-2xl border border-charcoal/10 bg-white p-4 shadow-[0_4px_18px_rgba(32,42,36,0.035)] sm:p-5;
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
.gift-editor-list {
    @apply max-h-[42rem] space-y-3 overflow-y-auto overscroll-contain pr-1;
    scrollbar-color: rgba(184, 134, 11, 0.45) transparent;
    scrollbar-width: thin;
}
.gift-editor {
    @apply min-w-0 rounded-xl border border-charcoal/10 bg-[#fdfcf9] p-3 transition duration-200 hover:border-gold/40 sm:p-4;
}
.gift-editor__summary {
    @apply grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-3 gap-y-1 border-b border-charcoal/[0.08] pb-3 sm:flex sm:gap-3;
}
.gift-editor__image {
    @apply row-span-2 sm:row-auto;
}
.gift-editor__price {
    @apply col-start-2 row-start-2 justify-self-start text-xs sm:col-auto sm:row-auto sm:text-sm;
}
.gift-editor__controls {
    @apply flex items-end gap-3 overflow-x-auto overscroll-x-contain px-0.5 pb-2 pt-3;
    scrollbar-color: rgba(184, 134, 11, 0.45) transparent;
    scrollbar-width: thin;
}
.gift-editor__attribute {
    @apply min-w-0;
    flex: 1 0 9rem;
}
.gift-editor__label {
    @apply mb-1.5 block truncate text-[10px] font-bold uppercase tracking-wider text-charcoal/55;
}
.gift-editor__quantity {
    @apply shrink-0;
    flex-basis: 6.5rem;
}
.gift-quantity {
    @apply flex h-11 items-center justify-between rounded-lg border border-charcoal/15 bg-white px-1 text-emerald-dark;
}
.gift-quantity button {
    @apply flex h-8 w-8 items-center justify-center rounded-md transition hover:bg-cream disabled:cursor-not-allowed disabled:opacity-30;
}
.gift-editor__add {
    @apply inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-emerald px-4 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40;
    flex-basis: 7.5rem;
}
.gift-editor__scroll-hint {
    @apply mt-1 flex items-center justify-end gap-1 text-[10px] font-semibold text-charcoal/45;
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
    .gift-editor {
        @apply transition-none hover:translate-y-0;
    }
}
</style>

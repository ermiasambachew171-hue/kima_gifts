<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { AlertCircle, ArrowRight, Check, Crown, Gem, LockKeyhole, Plus, ShieldCheck, Sparkles, Trash2, Truck, UserRound } from 'lucide-vue-next';
import type { Artist, ArtistServiceOffer, CartItem, CartTotals, Occasion, Product, SurprisePackage, SurpriseTier } from '@/Types';
import AppDatePicker from '@/Components/UI/AppDatePicker.vue';
import FormField from '@/Components/UI/FormField.vue';
import { t } from '@/Lib/i18n';
import {
    allPackages, allProducts, artistServiceLabel, artistServiceOffer, artistServiceOffers, artistServiceSelection,
    artists, localizedProduct, occasionPackageServiceLabel,
} from '@/Lib/data';
import { previewMode } from '@/Lib/environment';
import { serverMessage } from '@/Lib/serverMessages';
import { tomorrowStoreDateInput } from '@/Lib/dateLocale';
import { formatMoney, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { normalizePresetOptions } from '@/Lib/options';
import { occasionExtrasError, selectionConfigurationError, tierRequiresArtist } from '@/Lib/selection';
import { useShop } from '@/Stores/useShop';
import { useArtistAvailability } from '@/Composables/useArtistAvailability';

const props = defineProps<{
    occasion: Occasion;
    catalogPackages: SurprisePackage[];
    catalogArtists: Artist[];
}>();
const emit = defineEmits<{ checkout: [] }>();

const {
    state, subtotal, packageFee: estimatedPackageFee, serviceFee: estimatedServiceFee,
    artistFee: estimatedArtistFee, bundleDeliveryFee, serviceDeliveryFee,
    addItem, updateItemOptions, removeItem, syncPackageItems, unitPrice,
} = useShop();
const bundles = computed(() => props.catalogPackages.filter((item) => item.type === 'gift_bundle'));
const tierOrder: Record<SurpriseTier, number> = { standard: 0, vip: 1, vvip: 2 };
const tiers = computed(() => allPackages()
    .filter((item) => item.type === 'service_tier' && !!item.tier)
    .sort((a, b) => tierOrder[a.tier!] - tierOrder[b.tier!]));
const selectedBundle = computed(() => bundles.value.find((item) => item.slug === state.config.packageSlug));
const selectedTier = computed(() => tiers.value.find((item) => item.slug === state.config.servicePackageSlug));
const selectedArtist = computed(() => artists().find((item) => item.id === state.config.artistId));
const assignedArtists = computed(() => props.catalogArtists);
const availableAssignedArtists = computed(() => assignedArtists.value.filter((artist) => (
    artist.available && artistServiceOffers(artist).length > 0
)));
const minDate = tomorrowStoreDateInput();

function servicesFor(tier: SurprisePackage): string[] {
    return tier.occasionServices ?? [];
}
function tierIcon(tier: SurprisePackage) {
    if (tier.tier === 'vvip') return Crown;
    if (tier.tier === 'vip') return Gem;
    return Truck;
}
function tierCardClass(tier: SurprisePackage): string {
    const selected = selectedTier.value?.slug === tier.slug;
    if (selected) return 'border-gold bg-gradient-to-br from-emerald-deep via-emerald-dark to-emerald text-ivory shadow-xl shadow-emerald-deep/20 ring-2 ring-gold/70';
    if (tier.tier === 'vvip') return 'border-gold/60 bg-gradient-to-br from-gold/30 via-gold-light/50 to-ivory text-emerald-dark shadow-lg hover:-translate-y-1 hover:border-gold hover:shadow-xl';
    if (tier.tier === 'vip') return 'border-gold/35 bg-gradient-to-br from-gold/20 via-white to-ivory text-emerald-dark shadow-md hover:-translate-y-1 hover:border-gold hover:shadow-xl';
    return 'border-charcoal/10 bg-gradient-to-br from-white via-ivory to-emerald/5 text-emerald-dark shadow-sm hover:-translate-y-1 hover:border-emerald/40 hover:shadow-lg';
}
function tierForegroundClass(tier: SurprisePackage): string {
    return selectedTier.value?.slug === tier.slug ? 'text-ivory' : 'text-emerald-dark';
}
function tierMutedClass(tier: SurprisePackage): string {
    return selectedTier.value?.slug === tier.slug ? 'text-ivory/65' : 'text-charcoal/55';
}
function tierFeatureClass(tier: SurprisePackage): string {
    return selectedTier.value?.slug === tier.slug ? 'text-ivory/80' : 'text-charcoal/65';
}
function tierBorderClass(tier: SurprisePackage): string {
    if (selectedTier.value?.slug === tier.slug) return 'border-ivory/15';
    return tier.tier === 'vvip' ? 'border-gold/30' : 'border-charcoal/10';
}
function tierIconClass(tier: SurprisePackage): string {
    if (selectedTier.value?.slug === tier.slug) return 'bg-gold text-emerald-deep shadow-lg shadow-emerald-deep/20';
    return tier.tier === 'vvip' ? 'bg-gold/20 text-gold-dark' : 'bg-emerald/10 text-emerald';
}
function tierActionClass(tier: SurprisePackage): string {
    if (selectedTier.value?.slug === tier.slug) return 'bg-gold text-emerald-deep shadow-md';
    return tier.tier === 'vvip'
        ? 'bg-gold/25 text-emerald-deep group-hover:bg-emerald-deep group-hover:text-gold'
        : 'bg-charcoal/5 text-charcoal/60 group-hover:bg-emerald group-hover:text-ivory';
}
function priceFor(record: SurprisePackage): number {
    return state.currency === 'USD' ? record.priceUsd : record.priceEtb;
}
function money(value: number): string {
    return formatMoney(value, state.currency);
}
function deliveryPriceFor(record: SurprisePackage): number {
    return state.currency === 'USD' ? record.deliveryFeeUsd : record.deliveryFeeEtb;
}
function servicePrice(offer: ArtistServiceOffer): number {
    return state.currency === 'USD' ? offer.priceUsd : offer.priceEtb;
}
function defaultArtistServiceOffer(artist: Artist): ArtistServiceOffer | undefined {
    const defaultService = selectedTier.value?.defaultArtistService;
    return defaultService ? artistServiceOffer(artist, defaultService.id || defaultService.name) : undefined;
}
function isTierDefault(offer: ArtistServiceOffer): boolean {
    return !!selectedArtist.value && defaultArtistServiceOffer(selectedArtist.value)?.serviceId === offer.serviceId;
}
const selectedServiceOffer = computed(() => selectedArtist.value
    ? artistServiceSelection(selectedArtist.value, state.config.artistServiceId, state.config.artistService)
    : undefined);
const tierDefaultOffer = computed(() => selectedArtist.value
    ? defaultArtistServiceOffer(selectedArtist.value)
    : undefined);
function ensureArtistService(): void {
    if (!tierRequiresArtist(selectedTier.value) || !selectedArtist.value) return;
    const hasSavedService = state.config.artistServiceId !== null || !!state.config.artistService;
    const current = artistServiceSelection(selectedArtist.value, state.config.artistServiceId, state.config.artistService);
    if (current) {
        // Canonicalize valid legacy name/slug-only carts to the stable catalog ID.
        state.config.artistServiceId = current.serviceId;
        state.config.artistService = current.name;
    } else if (!hasSavedService) {
        const offer = defaultArtistServiceOffer(selectedArtist.value);
        state.config.artistServiceId = offer?.serviceId ?? null;
        state.config.artistService = offer?.name ?? null;
    }
    // An invalid saved pair stays invalid and visible in selectionError. Only
    // an explicitly empty choice may receive the tier default automatically.
}
function selectArtistService(offer: ArtistServiceOffer): void {
    if (!selectedArtist.value || !artistServiceOffers(selectedArtist.value).some((item) => item.serviceId === offer.serviceId)) return;
    state.config.artistServiceId = offer.serviceId;
    state.config.artistService = offer.name;
}

function optionSummary(product: Product, options: Record<string, number>): string {
    return product.attributes.flatMap((attribute) => {
        const option = attribute.options.find((candidate) => candidate.id === Number(options[attribute.id]));
        return option ? [`${attribute.name}: ${option.label}`] : [];
    }).join(' · ');
}
function optionMapKey(options: Record<string, number>): string {
    return JSON.stringify(Object.entries(options)
        .map(([attribute, option]): [number, number] => [Number(attribute), Number(option)])
        .sort((a, b) => a[0] - b[0]));
}

const includedRows = computed(() => {
    const bundle = selectedBundle.value;
    if (!bundle) return [];
    return (bundle.includedItems ?? []).flatMap((entry) => {
        const product = allProducts().find((item) => item.id === entry.productId);
        if (!product) return [];
        const options = normalizePresetOptions(product, entry);
        if (!options) return [];
        const unit = productPrice(product, state.currency) + selectedOptionsPrice(product, options, state.currency);
        return [{ entry, product, options, summary: optionSummary(product, options), total: unit * entry.quantity }];
    });
});
const includedProductIds = computed(() => new Set((selectedBundle.value?.includedItems ?? []).map((item) => item.productId)));
const includedLinesValid = computed(() => {
    const bundle = selectedBundle.value;
    if (!bundle) return false;
    const entries = bundle.includedItems ?? [];
    const lines = state.items.filter((item) => item.packageSlug === bundle.slug);
    if (!includedRows.value.length || includedRows.value.length !== entries.length || lines.length !== entries.length) return false;
    return includedRows.value.every(({ entry, options }) => {
        const line = lines.find((item) => item.packageItemId === entry.id);
        return !!line?.locked && line.quantity === entry.quantity && optionMapKey(line.selectedOptions) === optionMapKey(options);
    });
});

const extrasCatalog = computed(() => {
    const eligible = new Set(props.occasion.productIds ?? []);
    return allProducts().filter((product) => eligible.has(product.id) && !includedProductIds.value.has(product.id));
});
const extraSearch = ref('');
const extraCategory = ref('all');
const categoryOptions = computed(() => [
    { label: t('All gift categories'), value: 'all' },
    ...[...new Map(extrasCatalog.value.map((product) => [product.categorySlug, product.category])).entries()]
        .map(([value, label]) => ({ value, label })),
]);
const visibleExtras = computed(() => {
    const search = extraSearch.value.trim().toLocaleLowerCase();
    return extrasCatalog.value.filter((product) => (
        (extraCategory.value === 'all' || product.categorySlug === extraCategory.value)
        && (!search || `${product.name} ${product.category} ${product.shortDescription}`.toLocaleLowerCase().includes(search))
    ));
});
const extraOptions = reactive<Record<number, Record<string, number>>>({});
const extraQuantities = reactive<Record<number, number>>({});
const extraError = ref('');
const extraEditError = ref('');
const extraNotice = ref('');
const bundleNotice = ref('');
const tierError = ref('');

function defaultOptions(product: Product): Record<string, number> {
    // Customers must explicitly choose required options. Only server-owned
    // administrator presets may use the first-option fallback.
    return Object.fromEntries(product.attributes.map((attribute) => [attribute.id, 0]));
}
watch(extrasCatalog, (products) => {
    for (const product of products) {
        if (!extraOptions[product.id]) extraOptions[product.id] = defaultOptions(product);
        if (!extraQuantities[product.id]) extraQuantities[product.id] = 1;
    }
}, { immediate: true });
watch([extraSearch, extraCategory], () => { extraError.value = ''; extraEditError.value = ''; extraNotice.value = ''; });

const addedExtras = computed(() => state.items
    .filter((item) => !item.packageSlug && !item.locked)
    .map((item) => {
        const product = localizedProduct(item.product);
        const unit = unitPrice(item);
        return {
            item,
            product,
            unitPrice: unit,
            lineTotal: unit * item.quantity,
            optionLabel: optionSummary(product, item.selectedOptions),
        };
    }));

function extraBagQuantity(productId: number): number {
    return state.items.filter((item) => !item.packageSlug && item.product.id === productId)
        .reduce((sum, item) => sum + item.quantity, 0);
}
function addExtra(product: Product): void {
    extraError.value = '';
    extraEditError.value = '';
    extraNotice.value = '';
    if (!selectedBundle.value) {
        extraError.value = t('Choose a gift bundle before adding extras.');
        return;
    }
    if (includedProductIds.value.has(product.id)) {
        extraError.value = t('{name} is already locked in this bundle and cannot be added again.', { name: product.name });
        return;
    }
    const options = extraOptions[product.id] ?? defaultOptions(product);
    const missing = product.attributes.find((attribute) => attribute.required && !Number(options[attribute.id]));
    if (missing) {
        extraError.value = t('Choose {attribute} for {product}.', { attribute: missing.name, product: product.name });
        return;
    }
    const selected = Object.fromEntries(product.attributes.flatMap((attribute) => {
        const option = Number(options[attribute.id]);
        return option > 0 ? [[attribute.id, option]] : [];
    }));
    const requested = Math.min(50, Math.max(1, Math.floor(Number(extraQuantities[product.id] ?? 1))));
    const added = addItem(product, requested, selected, { openCart: false });
    if (!added) {
        extraError.value = state.mutationError ?? t('No additional stock is available for {name}.', { name: product.name });
        return;
    }
    extraQuantities[product.id] = 1;
    extraNotice.value = added === requested
        ? t('{count} × {name} added as an optional extra.', { count: added, name: product.name })
        : t('Only {count} × {name} could be added within the stock and configuration limits.', { count: added, name: product.name });
    state.cartOpen = false;
}

function changeExtraOption(item: CartItem, attributeId: number, event: Event): void {
    const select = event.target as HTMLSelectElement;
    const previous = item.selectedOptions[attributeId] ?? 0;
    const selected = Number(select.value);
    const next = { ...item.selectedOptions };
    // Zero is the UI's "no choice" value. Required attributes are rejected by
    // the store; optional attributes omit the key when no option is selected.
    if (selected === 0) delete next[attributeId];
    else next[attributeId] = selected;
    extraError.value = '';
    extraEditError.value = '';
    extraNotice.value = '';
    if (!updateItemOptions(item.key, next)) {
        extraEditError.value = state.mutationError ?? t('Choose valid options for {name}.', { name: item.product.name });
        // The reactive value did not change, so explicitly restore the DOM
        // selector as well as preserving the canonical saved option map.
        select.value = String(previous);
        return;
    }
    extraNotice.value = t('{name} options and price updated.', { name: item.product.name });
}

function deleteExtra(item: CartItem): void {
    if (item.locked || item.packageSlug) return;
    extraError.value = '';
    extraEditError.value = '';
    extraNotice.value = '';
    removeItem(item.key);
    extraNotice.value = t('{name} removed from your extras.', { name: item.product.name });
}

function selectBundle(slug: string): void {
    const bundle = bundles.value.find((item) => item.slug === slug);
    if (!bundle) return;
    const included = new Set((bundle.includedItems ?? []).map((item) => item.productId));
    const eligible = new Set(props.occasion.productIds ?? []);
    const removed = state.items.filter((item) => !item.packageSlug
        && (included.has(item.product.id) || !eligible.has(item.product.id)));
    // Drop old presets, newly conflicting gifts, and extras from another occasion.
    state.items = state.items.filter((item) => !item.packageSlug
        && eligible.has(item.product.id) && !included.has(item.product.id));
    state.config.checkoutMode = 'occasion_bundle';
    state.config.packageSlug = bundle.slug;
    state.config.occasionSlug = props.occasion.slug;
    if (!tiers.value.some((item) => item.slug === state.config.servicePackageSlug)) {
        state.config.servicePackageSlug = tiers.value.find((item) => item.tier === 'standard')?.slug ?? null;
    }
    const presetsRestored = syncPackageItems(bundle, allProducts());
    const tier = selectedTier.value;
    if (!tierRequiresArtist(tier) || !availableAssignedArtists.value.some((artist) => artist.id === state.config.artistId)) {
        state.config.artistId = null;
        state.config.artistServiceId = null;
        state.config.artistService = null;
    }
    ensureArtistService();
    bundleNotice.value = !presetsRestored
        ? t('The locked bundle gifts are incomplete or unavailable. Reselect the bundle to restore its exact contents.')
        : removed.length
            ? t('{names} removed because they are locked in {bundle} or are not eligible for this occasion.', {
                names: [...new Set(removed.map((item) => item.product.name))].join(', '), bundle: bundle.name,
            })
            : '';
    tierError.value = '';
    extraError.value = '';
    extraEditError.value = '';
    extraNotice.value = '';
    state.cartOpen = false;
}

function selectTier(slug: string): void {
    const tier = tiers.value.find((item) => item.slug === slug);
    if (!tier || !selectedBundle.value) return;
    tierError.value = '';
    if (tierRequiresArtist(tier) && !availableAssignedArtists.value.length) {
        tierError.value = t('No available artists are assigned to {occasion}. Choose Standard or ask the store to assign an artist.', { occasion: props.occasion.name });
        return;
    }
    state.config.checkoutMode = 'occasion_bundle';
    state.config.servicePackageSlug = tier.slug;
    if (!tierRequiresArtist(tier) || !availableAssignedArtists.value.some((artist) => artist.id === state.config.artistId)) {
        state.config.artistId = null;
        state.config.artistServiceId = null;
        state.config.artistService = null;
    }
    ensureArtistService();
}
function removeServiceTier(): void {
    state.config.servicePackageSlug = null;
    state.config.artistId = null;
    state.config.artistServiceId = null;
    state.config.artistService = null;
}
function selectArtist(id: number): void {
    const artist = availableAssignedArtists.value.find((item) => item.id === id);
    if (!artist || !tierRequiresArtist(selectedTier.value)) return;
    if (state.config.artistId !== id) {
        // Changing artist is an explicit new choice, so an old artist's service
        // must not leak into the new quote. Use this tier's default if offered.
        state.config.artistServiceId = null;
        state.config.artistService = null;
    }
    state.config.artistId = id;
    ensureArtistService();
}

const selectionError = computed(() => {
    if (tierRequiresArtist(selectedTier.value) && !availableAssignedArtists.value.length) {
        return t('VIP and VVIP need an assigned artist, but {occasion} has no available artist assignments.', { occasion: props.occasion.name });
    }
    if (tierRequiresArtist(selectedTier.value) && selectedArtist.value
        && selectedTier.value?.defaultArtistService && !tierDefaultOffer.value && !state.config.artistService) {
        return t('{artist} does not offer the {service} tier default. Choose one of the available services below.', {
            artist: selectedArtist.value.name, service: selectedTier.value.defaultArtistService.name,
        });
    }
    const base = selectionConfigurationError(state.config, selectedBundle.value, selectedArtist.value, t, selectedTier.value, props.occasion);
    if (base) return base;
    if (state.config.checkoutMode === 'occasion_bundle' && state.config.occasionSlug !== props.occasion.slug) {
        return t('Your saved bundle belongs to another occasion. Choose a bundle here to switch collections.');
    }
    const extrasError = occasionExtrasError(state.items, selectedBundle.value, props.occasion, t);
    if (extrasError) return extrasError;
    if (selectedBundle.value && !includedLinesValid.value) return t('The locked bundle gifts are incomplete or unavailable. Reselect the bundle to restore its exact contents.');
    if (tierRequiresArtist(selectedTier.value)) {
        if (!selectedArtist.value || !availableAssignedArtists.value.some((artist) => artist.id === selectedArtist.value?.id)) {
            return t('Choose an available artist assigned to {occasion}.', { occasion: props.occasion.name });
        }
        if (!state.config.deliveryDate || state.config.deliveryDate < minDate) return t('Choose a future delivery date for the selected artist.');
    }
    return null;
});

const clientQuote = computed<CartTotals>(() => {
    const bundleFee = estimatedPackageFee.value;
    const serviceFee = estimatedServiceFee.value;
    const bundleDelivery = selectedBundle.value && selectedTier.value ? bundleDeliveryFee.value : 0;
    const serviceDelivery = selectedBundle.value && selectedTier.value ? serviceDeliveryFee.value : 0;
    const delivery = bundleDelivery + serviceDelivery;
    return {
        currency: state.currency,
        subtotal: subtotal.value,
        packageFee: bundleFee,
        serviceFee,
        artistFee: estimatedArtistFee.value,
        deliveryFee: delivery,
        bundleDeliveryFee: bundleDelivery,
        serviceDeliveryFee: serviceDelivery,
        total: subtotal.value + bundleFee + serviceFee + estimatedArtistFee.value + delivery,
    };
});
const quoteBody = computed(() => ({
    currency: state.currency,
    items: state.items.filter((item) => !item.packageSlug).map((item) => ({
        product_id: item.product.id, quantity: item.quantity, options: item.selectedOptions,
    })),
    checkout_mode: 'occasion_bundle',
    package_slug: state.config.packageSlug,
    service_package_slug: state.config.servicePackageSlug,
    occasion_slug: state.config.occasionSlug,
    artist_id: state.config.artistId,
    artist_service_id: state.config.artistServiceId ?? selectedServiceOffer.value?.serviceId ?? null,
    artist_service: selectedServiceOffer.value?.name ?? state.config.artistService,
    delivery: { date: state.config.deliveryDate },
}));
const availabilityEnabled = computed(() => !previewMode && tierRequiresArtist(selectedTier.value)
    && !!selectedArtist.value && !!selectedServiceOffer.value && !!selectedBundle.value
    && state.config.occasionSlug === props.occasion.slug);
const {
    unavailableDates: disabledArtistDates, errors: availabilityErrors,
    error: availabilityError, loading: availabilityLoading, refresh: refreshAvailability,
} = useArtistAvailability(
    quoteBody,
    availabilityEnabled,
    computed(() => selectedArtist.value?.unavailableDates),
);
const quoteKey = computed(() => JSON.stringify(quoteBody.value));
const serverQuote = ref<CartTotals | null>(null);
const quotedKey = ref('');
const quoting = ref(false);
const quoteError = ref('');
const quoteErrors = ref<Record<string, string[]>>({});
const visibleErrors = computed(() => [...new Set([
    selectionError.value,
    ...Object.values(availabilityErrors.value).flat(),
    ...Object.values(quoteErrors.value).flat(),
    quoteError.value,
].filter((message): message is string => !!message))]);
const dateError = computed(() => {
    const messages = [
        ...(quoteErrors.value['delivery.date'] ?? []),
        ...(quoteErrors.value.artist_id ?? []).filter((message) => message.toLowerCase().includes('unavailable')),
        ...(availabilityErrors.value['delivery.date'] ?? []),
        ...(availabilityErrors.value.availability ?? []),
    ];
    if (selectedArtist.value && state.config.deliveryDate && disabledArtistDates.value.includes(state.config.deliveryDate)) {
        messages.unshift(t('{artist} is unavailable for this exact configuration on the selected date. Choose another date.', { artist: selectedArtist.value.name }));
    }
    return messages.length ? messages.map((message) => serverMessage(message)).join(' ') : undefined;
});
let quoteTimer: number | undefined;
let quoteVersion = 0;
const quoteCurrent = computed(() => !!serverQuote.value && quotedKey.value === quoteKey.value
    && serverQuote.value.currency === state.currency && !selectionError.value);
const displayQuote = computed(() => quoteCurrent.value ? serverQuote.value! : clientQuote.value);
const canContinue = computed(() => !!selectedBundle.value && !!selectedTier.value && !selectionError.value
    && !availabilityError.value && !availabilityLoading.value && !quoting.value
    && (previewMode || quoteCurrent.value));

function xsrfToken(): string {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
}
function errorMessage(result: { message?: string; errors?: Record<string, string[]> }): string {
    return Object.values(result.errors ?? {}).flat()[0] ?? result.message ?? t('The exact total could not be calculated.');
}
async function refreshQuote(): Promise<boolean> {
    const version = ++quoteVersion;
    const key = quoteKey.value;
    serverQuote.value = null;
    quotedKey.value = '';
    quoteError.value = '';
    quoteErrors.value = {};
    if (selectionError.value || !selectedBundle.value || !selectedTier.value) return false;
    if (previewMode) return true;
    quoting.value = true;
    try {
        const response = await fetch('/api/v1/cart/calculate', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
            body: JSON.stringify(quoteBody.value),
        });
        const result = await response.json() as {
            currency: CartTotals['currency']; subtotal: number; package_fee: number; service_fee?: number;
            artist_fee: number; delivery_fee: number; bundle_delivery_fee: number; service_delivery_fee: number; total: number;
            message?: string; errors?: Record<string, string[]>;
        };
        if (version !== quoteVersion) return false;
        if (!response.ok) {
            quoteErrors.value = result.errors ?? {};
            quoteError.value = errorMessage(result);
            return false;
        }
        serverQuote.value = {
            currency: result.currency,
            subtotal: Number(result.subtotal),
            packageFee: Number(result.package_fee),
            serviceFee: Number(result.service_fee ?? 0),
            artistFee: Number(result.artist_fee),
            deliveryFee: Number(result.delivery_fee),
            bundleDeliveryFee: Number(result.bundle_delivery_fee),
            serviceDeliveryFee: Number(result.service_delivery_fee),
            total: Number(result.total),
        };
        quotedKey.value = key;
        return true;
    } catch (exception) {
        if (version === quoteVersion) {
            quoteError.value = exception instanceof Error ? exception.message : t('The exact total could not be calculated.');
            quoteErrors.value = { quote: [quoteError.value] };
        }
        return false;
    } finally {
        if (version === quoteVersion) quoting.value = false;
    }
}
function scheduleQuote(): void {
    if (quoteTimer) window.clearTimeout(quoteTimer);
    serverQuote.value = null;
    quotedKey.value = '';
    quoteError.value = '';
    quoteErrors.value = {};
    quoteTimer = window.setTimeout(() => void refreshQuote(), 250);
}
watch(quoteKey, scheduleQuote, { immediate: true });
onBeforeUnmount(() => {
    quoteVersion++;
    if (quoteTimer) window.clearTimeout(quoteTimer);
});

onMounted(() => {
    // Rebuild a saved occasion selection from the current administrator catalog.
    if (state.config.checkoutMode === 'occasion_bundle'
        && state.config.occasionSlug === props.occasion.slug
        && state.config.packageSlug
        && selectedBundle.value) {
        selectBundle(state.config.packageSlug);
        if (state.config.servicePackageSlug && selectedTier.value) selectTier(state.config.servicePackageSlug);
    }
});

async function continueToCheckout(): Promise<void> {
    if (selectionError.value || !selectedBundle.value || !selectedTier.value) return;
    if (!previewMode && availabilityEnabled.value && !await refreshAvailability()) return;
    if (!previewMode && !quoteCurrent.value && !await refreshQuote()) return;
    if (!canContinue.value || availabilityError.value || (!previewMode && !quoteCurrent.value)) return;
    emit('checkout');
}
</script>

<template>
    <div class="space-y-8">
        <section id="occasion-bundles" class="scroll-mt-28 rounded-3xl border border-charcoal/10 bg-white p-4 shadow-sm" aria-labelledby="bundle-step-title">
            <div class="flex flex-col justify-between gap-1 sm:flex-row sm:items-end sm:gap-3">
                <div><p class="eyebrow hidden sm:inline-flex">01 · {{ t('Gift bundle') }}</p><h2 id="bundle-step-title" class="mt-1 font-display text-2xl leading-8 text-emerald-dark">{{ t('Choose a preconfigured bundle') }}</h2></div>
                <p class="max-w-sm text-[11px] leading-4 text-charcoal/55 sm:text-xs sm:leading-5">{{ t('Each bundle includes its gifts and bundle fee.') }}</p>
            </div>
            <div class="mt-2 grid gap-3 sm:mt-3 md:grid-cols-2 xl:grid-cols-3" role="group" :aria-label="t('Available gift bundles')">
                <button v-for="bundle in bundles" :key="bundle.id" type="button" class="relative rounded-2xl border p-4 text-left transition" :class="selectedBundle?.slug === bundle.slug ? 'border-gold bg-gold/10 ring-2 ring-gold/30' : 'border-charcoal/10 bg-ivory/50 hover:border-gold/60'" :aria-pressed="selectedBundle?.slug === bundle.slug" @click="selectBundle(bundle.slug)">
                    <span v-if="selectedBundle?.slug === bundle.slug" class="absolute right-3 top-3 flex h-7 w-7 items-center justify-center rounded-full bg-emerald text-white"><Check class="h-4 w-4" /></span>
                    <span class="block pr-8 font-display text-xl leading-7 text-emerald-dark">{{ bundle.name }}</span>
                    <span class="mt-1 line-clamp-2 block text-xs leading-5 text-charcoal/55">{{ bundle.tagline }}</span>
                    <span class="mt-2 block text-[10px] font-bold uppercase tracking-wider text-gold-dark">{{ t('{count} locked gifts', { count: bundle.includedItems?.length ?? 0 }) }}</span>
                    <span class="mt-2 block border-t border-charcoal/10 pt-2"><span class="flex items-end justify-between gap-3"><span class="text-[11px] text-charcoal/50">{{ t('Bundle fee · gifts itemized separately') }}</span><strong class="text-sm text-emerald-dark">{{ money(priceFor(bundle)) }}</strong></span><span class="mt-1 flex justify-between gap-3 text-[11px] font-semibold text-gold-dark"><span>{{ t('Bundle delivery') }}</span><span>+{{ money(deliveryPriceFor(bundle)) }}</span></span></span>
                </button>
            </div>
        </section>

        <template v-if="selectedBundle">
            <section id="bundle-contents" class="scroll-mt-28 rounded-3xl border border-charcoal/10 bg-white p-5 shadow-sm sm:p-7" aria-labelledby="contents-step-title">
                <div class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gold/15 text-gold-dark"><LockKeyhole class="h-5 w-5" /></span><div><p class="eyebrow">02 · {{ t('Included in {bundle}', { bundle: selectedBundle.name }) }}</p><h2 id="contents-step-title" class="mt-2 font-display text-3xl text-emerald-dark">{{ t('Your locked gift selections') }}</h2><p class="mt-2 max-w-2xl text-sm leading-6 text-charcoal/55">{{ t('These administrator-preset gifts, quantities, and options are read-only. They cannot be removed, increased, or added again as extras.') }}</p></div></div>
                <p v-if="bundleNotice" class="mt-4 rounded-xl bg-gold/10 p-3 text-sm text-gold-dark" aria-live="polite">{{ bundleNotice }}</p>
                <p v-if="!includedRows.length" class="mt-5 rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ t('This bundle has no available preset gifts. Choose another bundle or contact the store for review.') }}</p>
                <div v-if="includedRows.length" class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-locked-grid>
                    <article v-for="row in includedRows" :key="row.entry.id" class="flex min-w-0 gap-3 rounded-xl border border-emerald/10 bg-emerald/5 p-3" data-locked-gift :data-product-id="row.product.id">
                        <img :src="row.product.image" :alt="row.product.name" class="h-16 w-16 shrink-0 rounded-lg object-cover" />
                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2"><h3 class="text-sm font-bold leading-5 text-emerald-dark">{{ row.product.name }}</h3><span class="shrink-0 rounded-full bg-emerald px-2 py-0.5 text-[10px] font-bold text-white">{{ t('Qty {count}', { count: row.entry.quantity }) }}</span></div>
                            <p v-if="row.summary" class="mt-1 line-clamp-2 text-[11px] leading-4 text-gold-dark">{{ row.summary }}</p>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[11px]"><span class="flex items-center gap-1 font-bold text-charcoal/45"><LockKeyhole class="h-3 w-3" />{{ t('Locked · read-only') }}</span><span class="font-semibold text-emerald-dark">{{ money(row.total) }}</span></div>
                        </div>
                    </article>
                </div>
            </section>

            <section id="occasion-extras" class="scroll-mt-28 rounded-3xl border border-charcoal/10 bg-white p-4 shadow-sm sm:p-6" aria-labelledby="extras-step-title">
                <p class="eyebrow">03 · {{ t('Optional extras') }}</p><h2 id="extras-step-title" class="mt-1 font-display text-2xl text-emerald-dark">{{ t('Add other active gifts') }}</h2><p class="mt-1 max-w-2xl text-xs leading-5 text-charcoal/55">{{ t('Only active gifts assigned to {occasion} appear here, except gifts already included in {bundle}. Extras have their own prices, options, quantities, and stock checks.', { occasion: occasion.name, bundle: selectedBundle.name }) }}</p>
                <div class="mt-4 grid gap-3 rounded-xl bg-ivory/70 p-3 sm:grid-cols-[minmax(0,1fr)_220px]">
                    <label><span class="field-label">{{ t('Search extra gifts') }}</span><input v-model="extraSearch" type="search" class="field" :placeholder="t('Search by gift or category')" /></label>
                    <label><span class="field-label">{{ t('Gift category') }}</span><select v-model="extraCategory" class="field"><option v-for="option in categoryOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select></label>
                </div>
                <p v-if="extraError" class="mt-3 flex items-center gap-2 rounded-xl bg-red-50 p-3 text-sm text-red-700" role="alert"><AlertCircle class="h-4 w-4" />{{ serverMessage(extraError) }}</p>
                <p v-if="extraNotice" class="mt-3 rounded-xl bg-emerald/10 p-3 text-sm text-emerald-dark" aria-live="polite">{{ extraNotice }}</p>
                <div v-if="visibleExtras.length" class="compact-scroll mt-4 max-h-[400px] overflow-y-auto overscroll-contain pr-2" data-extras-scroll tabindex="0" role="region" :aria-label="t('Optional extras')">
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <article v-for="product in visibleExtras" :key="product.id" class="flex flex-col rounded-xl border border-charcoal/10 bg-ivory/40 p-2.5" data-extra-gift :data-product-id="product.id">
                            <div class="flex items-center gap-2">
                                <img :src="product.image" :alt="product.name" class="h-12 w-12 shrink-0 rounded-lg object-cover" loading="lazy" />
                                <div class="min-w-0 flex-1"><p class="truncate text-[8px] font-bold uppercase tracking-widest text-gold-dark">{{ product.category }}</p><h3 class="mt-0.5 line-clamp-2 font-display text-sm leading-4 text-emerald-dark">{{ product.name }}</h3><p class="mt-0.5 text-[10px] font-semibold text-emerald-dark">{{ money(productPrice(product, state.currency)) }}</p></div>
                            </div>
                            <div class="mt-2 flex flex-nowrap items-center gap-1" data-extra-controls>
                                <label v-for="attribute in product.attributes" :key="attribute.id" class="min-w-0 flex-1">
                                    <span class="sr-only">{{ attribute.name }}<template v-if="attribute.required"> *</template> — {{ product.name }}</span>
                                    <select v-model="extraOptions[product.id]![attribute.id]" class="field extra-compact-control" :title="attribute.name" :aria-label="t('Choose {attribute} for {product}.', { attribute: attribute.name, product: product.name })" :data-attribute-id="attribute.id">
                                        <option v-if="attribute.required" :value="0">{{ attribute.name }} *</option><option v-else :value="0">{{ t('No option') }}</option>
                                        <option v-for="option in attribute.options" :key="option.id" :value="option.id">{{ option.label }}<template v-if="state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb"> · +{{ money(state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb) }}</template></option>
                                    </select>
                                </label>
                                <label class="ml-auto w-11 shrink-0"><span class="sr-only">{{ t('Quantity') }} — {{ product.name }}</span><input v-model.number="extraQuantities[product.id]!" type="number" min="1" max="50" step="1" class="field extra-compact-control extra-compact-quantity" :title="t('Quantity')" :aria-label="t('Extra quantity for {name}', { name: product.name })" /></label>
                                <button type="button" class="btn-forest extra-add-button shrink-0" :aria-label="t('Add extra')" @click="addExtra(product)"><Plus class="h-3.5 w-3.5 shrink-0" /><span class="max-[359px]:hidden">{{ t('Add extra') }}</span></button>
                            </div>
                            <p class="mt-1 text-right text-[9px] font-semibold leading-3 text-charcoal/45">{{ extraBagQuantity(product.id) ? t('{count} in your bag', { count: extraBagQuantity(product.id) }) : t('Not added yet') }}</p>
                        </article>
                    </div>
                </div>
                <div v-else class="mt-4 rounded-2xl border border-dashed border-charcoal/20 p-6 text-center text-sm text-charcoal/55">{{ t('No extra gifts match those filters.') }}</div>

                <div v-if="addedExtras.length" class="mt-5 rounded-2xl border border-gold/25 bg-gold/5 p-4" data-added-extras>
                    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-start">
                        <div><h3 class="font-display text-xl text-emerald-dark">{{ t('Added extras') }}</h3><p class="mt-1 max-w-2xl text-xs leading-5 text-charcoal/55">{{ t('Change an option to recalculate this gift and the occasion total. Each configuration has its own delete button.') }}</p></div>
                        <span class="shrink-0 rounded-full bg-white px-3 py-1 text-[10px] font-bold text-gold-dark">{{ t('{count} configurations', { count: addedExtras.length }) }}</span>
                    </div>
                    <p v-if="extraEditError" class="mt-3 flex items-start gap-2 rounded-xl bg-red-50 p-3 text-sm text-red-700" role="alert"><AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />{{ serverMessage(extraEditError) }}</p>
                    <div class="mt-4 space-y-3">
                        <article v-for="(row, index) in addedExtras" :key="row.item.key" class="rounded-xl border border-charcoal/10 bg-white p-3 shadow-sm" data-added-extra :data-line-key="row.item.key" :data-product-id="row.product.id">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                                <img :src="row.product.image" :alt="row.product.name" class="h-16 w-16 shrink-0 rounded-lg object-cover" />
                                <div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><h4 class="font-display text-lg leading-6 text-emerald-dark">{{ row.product.name }}</h4><span class="rounded-full bg-emerald/10 px-2 py-0.5 text-[10px] font-bold text-emerald-dark">{{ t('Qty {count}', { count: row.item.quantity }) }}</span></div><p v-if="row.optionLabel" class="mt-1 text-[11px] leading-5 text-gold-dark" data-added-option-summary>{{ row.optionLabel }}</p><p v-else class="mt-1 text-[11px] text-charcoal/45">{{ t('No options selected') }}</p></div>
                                <div class="flex shrink-0 items-center justify-between gap-3 sm:flex-col sm:items-end">
                                    <div class="text-right"><p class="text-[10px] font-bold uppercase tracking-wider text-charcoal/40">{{ t('Unit price') }}</p><p class="text-sm font-bold text-emerald-dark" data-extra-unit-price>{{ money(row.unitPrice) }}</p><p class="mt-1 text-[10px] text-charcoal/45">{{ t('Line total') }} · <span class="font-bold text-emerald-dark" data-extra-line-total>{{ money(row.lineTotal) }}</span></p></div>
                                    <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 px-3 py-2 text-xs font-bold text-red-700 transition hover:bg-red-50" :aria-label="t('Delete {name} configuration {number}', { name: row.product.name, number: index + 1 })" :data-delete-extra="row.item.key" @click="deleteExtra(row.item)"><Trash2 class="h-4 w-4" />{{ t('Delete') }}</button>
                                </div>
                            </div>
                            <div v-if="row.product.attributes.length" class="mt-3 grid gap-2 sm:grid-cols-2">
                                <label v-for="attribute in row.product.attributes" :key="attribute.id" class="min-w-0"><span class="field-label">{{ attribute.name }}<template v-if="attribute.required"> *</template></span><select class="field" :value="row.item.selectedOptions[attribute.id] ?? 0" :aria-label="t('Choose {attribute} for {product} configuration {number}', { attribute: attribute.name, product: row.product.name, number: index + 1 })" :data-added-attribute-id="attribute.id" @change="changeExtraOption(row.item, attribute.id, $event)"><option :value="0">{{ attribute.required ? `${attribute.name} *` : t('No option') }}</option><option v-for="option in attribute.options" :key="option.id" :value="option.id">{{ option.label }}<template v-if="state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb"> · +{{ money(state.currency === 'USD' ? option.extraPriceUsd : option.extraPriceEtb) }}</template></option></select></label>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <section id="occasion-tier" class="scroll-mt-28 rounded-3xl border border-charcoal/10 bg-white p-5 shadow-sm sm:p-7" aria-labelledby="tier-step-title">
                <div class="flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gold/15 text-gold-dark"><Sparkles class="h-5 w-5" /></span><div><p class="eyebrow">04 · {{ t('Surprise service tier') }}</p><h2 id="tier-step-title" class="mt-2 font-display text-3xl text-emerald-dark">{{ t('Choose the experience below the gifts') }}</h2><p class="mt-2 max-w-2xl text-sm leading-6 text-charcoal/55">{{ t('The tier is independent of {bundle}. Its listed personal services are included in the tier fee; artist participation fees remain separate.', { bundle: selectedBundle.name }) }}</p></div></div>
                <p v-if="!tiers.length" class="mt-5 rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ t('No surprise service tiers are currently available. Please contact the store before placing this occasion order.') }}</p>
                <div v-if="tiers.length" class="mt-5 grid items-stretch gap-4 md:grid-cols-3" role="group" :aria-label="t('Surprise service tiers')">
                    <button v-for="tier in tiers" :key="tier.id" type="button" class="group relative flex min-w-0 flex-col overflow-hidden rounded-2xl border-2 p-4 text-left transition duration-200 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-gold/40 disabled:cursor-not-allowed disabled:opacity-55 disabled:hover:translate-y-0" :class="tierCardClass(tier)" :aria-pressed="selectedTier?.slug === tier.slug" :disabled="tierRequiresArtist(tier) && !availableAssignedArtists.length" @click="selectTier(tier.slug)" :data-tier-slug="tier.slug">
                        <span class="pointer-events-none absolute -right-10 -top-10 h-32 w-32 rounded-full bg-gold/10 blur-2xl" aria-hidden="true"></span>
                        <span class="relative flex items-center justify-between gap-3">
                            <span class="flex h-11 w-11 items-center justify-center rounded-xl transition" :class="tierIconClass(tier)"><component :is="tierIcon(tier)" class="h-5 w-5" /></span>
                            <span class="flex h-7 min-w-7 items-center justify-center rounded-full border-2 transition-all" :class="tierActionClass(tier)" data-tier-check><Check v-if="selectedTier?.slug === tier.slug" class="h-4 w-4" stroke-width="3" /><span v-else class="h-2 w-2 rounded-full bg-current opacity-40"></span></span>
                        </span>
                        <span class="relative mt-3 text-[10px] font-bold uppercase tracking-[.2em]" :class="selectedTier?.slug === tier.slug ? 'text-gold' : 'text-gold-dark'">{{ t(tier.tier ?? '') }}</span>
                        <span class="relative mt-0.5 block font-display text-2xl" :class="tierForegroundClass(tier)">{{ tier.name }}</span>
                        <span class="relative mt-2 block"><span class="flex items-baseline gap-2"><strong class="font-display text-xl" :class="tierForegroundClass(tier)">{{ money(priceFor(tier)) }}</strong><span class="text-[10px]" :class="tierMutedClass(tier)">{{ t('Tier fee') }}</span></span><span class="mt-1 flex justify-between gap-3 text-[11px] font-semibold" :class="tierMutedClass(tier)"><span>{{ t('Tier delivery / equipment') }}</span><span>+{{ money(deliveryPriceFor(tier)) }}</span></span></span>
                        <span class="my-3 block border-t" :class="tierBorderClass(tier)"></span>
                        <span class="relative flex-1">
                            <ul class="space-y-2 text-xs leading-5" :class="tierFeatureClass(tier)"><li v-for="service in servicesFor(tier)" :key="service" class="flex gap-2"><Check class="mt-0.5 h-3.5 w-3.5 shrink-0 text-gold" stroke-width="2.5" /><span>{{ occasionPackageServiceLabel(tier, service) }}</span></li></ul>
                            <span v-if="tier.defaultArtistService" class="mt-3 block rounded-lg bg-gold/10 px-2 py-1.5 text-[11px] font-bold leading-5" :class="tierMutedClass(tier)">{{ t('Default artist service') }}: {{ t(tier.defaultArtistService.name) }}</span>
                            <span class="mt-3 block text-[11px] font-semibold leading-5" :class="tierMutedClass(tier)">{{ tierRequiresArtist(tier) ? t('Artist required · each service priced separately') : t('Delivery person only · no artist selection') }}</span>
                            <span v-if="tierRequiresArtist(tier) && !availableAssignedArtists.length" class="mt-2 block text-xs font-bold text-red-700">{{ t('Unavailable: no assigned artist') }}</span>
                        </span>
                        <span class="relative mt-4 flex min-h-10 items-center justify-center gap-2 rounded-xl px-3 py-2 text-xs font-bold transition" :class="tierActionClass(tier)" data-tier-action>
                            <Check v-if="selectedTier?.slug === tier.slug" class="h-4 w-4" stroke-width="3" />{{ selectedTier?.slug === tier.slug ? t('Selected') : t('Choose this tier') }}
                        </span>
                    </button>
                </div>
                <p v-if="tierError" class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700" role="alert">{{ tierError }}</p>

                <div v-if="tierRequiresArtist(selectedTier)" id="artist-booking" class="mt-7 scroll-mt-28 rounded-2xl border-2 border-gold/35 bg-white p-5 shadow-lg sm:p-6">
                    <p class="eyebrow">05 · {{ t('Artist and service') }}</p>
                    <h3 class="mt-1 flex items-center gap-2 font-display text-3xl text-emerald-dark"><UserRound class="h-6 w-6 text-gold-dark" />{{ t('Choose an artist assigned to {occasion}', { occasion: occasion.name }) }}</h3>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-charcoal/60">{{ t('Compare artists, then choose a specific service. Every service shows its own price, and the bundle, tier, artist, and delivery total updates immediately.') }}</p>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3" role="group" :aria-label="t('Assigned artists')">
                        <button v-for="artist in assignedArtists" :key="artist.id" type="button" class="flex min-w-0 items-center gap-4 rounded-2xl border-2 bg-ivory/60 p-4 text-left transition focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-gold/30 disabled:cursor-not-allowed disabled:opacity-50" :class="state.config.artistId === artist.id ? 'border-gold bg-gold/10 ring-2 ring-gold/25' : 'border-charcoal/10 hover:border-gold/60'" :aria-pressed="state.config.artistId === artist.id" :disabled="!artist.available || !artistServiceOffers(artist).length" @click="selectArtist(artist.id)">
                            <img :src="artist.avatar" :alt="artist.name" class="h-20 w-20 shrink-0 rounded-2xl object-cover" />
                            <span class="min-w-0 flex-1"><strong class="block font-display text-xl text-emerald-dark">{{ artist.name }}</strong><span class="mt-1 block text-xs font-semibold text-gold-dark">{{ t('Individual service prices') }}</span><span class="mt-1 block text-xs leading-5 text-charcoal/55">{{ artistServiceOffers(artist).length }} {{ t('priced services') }} · {{ !artist.available ? t('Unavailable') : !artistServiceOffers(artist).length ? t('No active services') : t('Available') }}</span></span>
                            <Check v-if="state.config.artistId === artist.id" class="h-5 w-5 shrink-0 text-gold-dark" />
                        </button>
                    </div>

                    <fieldset v-if="selectedArtist" id="artist-service-options" class="mt-7 border-t border-charcoal/10 pt-6">
                        <legend class="px-0 font-display text-2xl text-emerald-dark">{{ t('Choose {artist}’s service', { artist: selectedArtist.name }) }}</legend>
                        <p class="mt-1 text-sm leading-6 text-charcoal/55">{{ t('Prices are individual to this artist and service. The tier default is marked; you may choose another active service offered by this artist.') }}</p>
                        <div v-if="artistServiceOffers(selectedArtist).length" id="artist-service" role="radiogroup" :aria-label="t('Available artist services')" class="mt-4 grid gap-3 md:grid-cols-2">
                            <label v-for="offer in artistServiceOffers(selectedArtist)" :key="offer.id" class="relative flex cursor-pointer items-start gap-3 rounded-2xl border-2 p-4 transition focus-within:ring-4 focus-within:ring-gold/25" :class="selectedServiceOffer?.serviceId === offer.serviceId ? 'border-gold bg-gold/10 shadow-md' : 'border-charcoal/10 bg-ivory/45 hover:border-gold/55'" :data-service-card="offer.name">
                                <input type="radio" name="artist-service" :value="offer.serviceId" :checked="selectedServiceOffer?.serviceId === offer.serviceId" :aria-label="`${artistServiceLabel(selectedArtist, offer.name)} — ${money(servicePrice(offer))}`" class="sr-only" :data-artist-service="offer.name" @change="selectArtistService(offer)" />
                                <span class="min-w-0 flex-1"><span class="flex flex-wrap items-center gap-2"><strong class="text-sm leading-5 text-emerald-dark">{{ artistServiceLabel(selectedArtist, offer.name) }}</strong><span v-if="isTierDefault(offer)" class="rounded-full bg-emerald px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-white">{{ t('Tier default') }}</span></span><span class="mt-2 block font-display text-2xl font-bold text-gold-dark">{{ money(servicePrice(offer)) }}</span><span class="mt-1 block text-[11px] font-semibold" :class="selectedServiceOffer?.serviceId === offer.serviceId ? 'text-emerald' : 'text-charcoal/45'">{{ selectedServiceOffer?.serviceId === offer.serviceId ? t('Selected · total updated') : t('Choose this service') }}</span></span>
                                <span class="mt-1 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2" :class="selectedServiceOffer?.serviceId === offer.serviceId ? 'border-gold bg-gold text-emerald-deep' : 'border-charcoal/25'"><Check v-if="selectedServiceOffer?.serviceId === offer.serviceId" class="h-3 w-3" stroke-width="3" /></span>
                            </label>
                        </div>
                        <p v-else class="mt-4 rounded-xl bg-red-50 p-4 text-sm text-red-700">{{ t('This artist has no active priced services. Choose another artist or ask an administrator to configure their offers.') }}</p>
                        <p v-if="selectedTier?.defaultArtistService && !tierDefaultOffer" class="mt-4 rounded-xl bg-gold/10 p-3 text-sm leading-6 text-gold-dark">{{ t('{artist} does not offer the tier default “{service}”. Choose another visible service; no service is selected automatically.', { artist: selectedArtist.name, service: selectedTier.defaultArtistService.name }) }}</p>
                        <p v-if="selectionError && !selectedServiceOffer" class="mt-3 text-sm font-semibold text-red-700" role="alert">{{ selectionError }}</p>
                    </fieldset>

                    <div v-if="selectedArtist" class="mt-6 grid items-start gap-4 lg:grid-cols-2">
                        <FormField :label="t('Delivery / appearance date')" :error="dateError ?? (selectionError && !state.config.deliveryDate ? selectionError : undefined)" for="delivery-date">
                            <AppDatePicker id="delivery-date" :model-value="state.config.deliveryDate" :min-date="minDate" :disabled-dates="disabledArtistDates" :placeholder="t('Choose a date')" @update:model-value="state.config.deliveryDate = ($event as string | null)" />
                        </FormField>
                        <div class="rounded-2xl bg-emerald-deep p-4 text-ivory" aria-live="polite"><p class="text-[10px] font-bold uppercase tracking-widest text-gold">{{ t('Selected artist service') }}</p><p class="mt-1 text-sm font-bold">{{ selectedServiceOffer ? artistServiceLabel(selectedArtist, selectedServiceOffer.name) : t('Service required') }}</p><p class="mt-2 font-display text-2xl text-gold">{{ selectedServiceOffer ? money(servicePrice(selectedServiceOffer)) : money(0) }}</p></div>
                    </div>
                </div>
                <p v-else-if="selectedTier" class="mt-5 flex items-center gap-2 rounded-xl bg-emerald/5 p-4 text-sm text-emerald-dark"><ShieldCheck class="h-5 w-5" />{{ t('Standard is delivery-person-only. No artist is selected or charged.') }}</p>
            </section>

            <section v-if="selectedTier" class="rounded-3xl bg-emerald-deep p-5 text-ivory shadow-xl sm:p-7" aria-labelledby="occasion-summary-title">
                <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end"><div><p class="eyebrow text-gold">{{ t('Your occasion selection') }}</p><h2 id="occasion-summary-title" class="mt-2 font-display text-3xl">{{ selectedBundle.name }} <span class="italic text-gold">+ {{ selectedTier.name }}</span></h2><dl class="mt-5 grid max-w-2xl gap-2 text-sm"><div class="flex justify-between gap-4 text-ivory/65"><dt>{{ t('Gifts and extras subtotal') }}</dt><dd>{{ money(displayQuote.subtotal) }}</dd></div><div class="flex justify-between gap-4 text-ivory/65"><dt>{{ t('Gift bundle fee') }}</dt><dd>{{ money(displayQuote.packageFee) }}</dd></div><div class="flex justify-between gap-4 text-ivory/65"><dt>{{ t('Surprise tier fee') }}</dt><dd>{{ money(displayQuote.serviceFee) }}</dd></div><div v-if="selectedServiceOffer" class="flex justify-between gap-4 text-ivory/65"><dt>{{ t('Artist service') }}<span v-if="selectedArtist"> · {{ artistServiceLabel(selectedArtist, selectedServiceOffer.name) }}</span></dt><dd>{{ money(displayQuote.artistFee) }}</dd></div><div class="flex justify-between gap-4 text-ivory/65"><dt>{{ t('Bundle delivery') }}</dt><dd>{{ money(displayQuote.bundleDeliveryFee) }}</dd></div><div class="flex justify-between gap-4 text-ivory/65"><dt>{{ t('Tier delivery / equipment') }}</dt><dd>{{ money(displayQuote.serviceDeliveryFee) }}</dd></div><div class="mt-2 flex items-end justify-between gap-4 border-t border-ivory/15 pt-4"><dt class="font-bold">{{ t('Total') }}</dt><dd class="font-display text-3xl text-gold">{{ money(displayQuote.total) }}</dd></div></dl><p class="mt-3 text-xs leading-5 text-ivory/50">{{ quoteCurrent ? t('Server-confirmed price, stock, availability, and membership checks.') : previewMode ? t('Static preview estimate; no real order or payment.') : t('Estimate while the authoritative server total is updated.') }}</p></div>
                    <div class="flex flex-col gap-3 lg:min-w-72"><button type="button" class="btn-outline border-ivory/30 px-5 text-ivory" @click="state.cartOpen = true">{{ t('Review bag') }}</button><button type="button" class="btn-gold px-5" :disabled="!canContinue" @click="continueToCheckout">{{ quoting ? t('Updating exact total…') : t('Continue to delivery & checkout') }}<ArrowRight class="ml-2 inline h-4 w-4" /></button><button v-if="selectedTier" type="button" class="text-xs text-ivory/50 underline underline-offset-4" @click="removeServiceTier">{{ t('Remove surprise tier') }}</button></div>
                </div>
                <section v-if="visibleErrors.length" class="mt-5 rounded-xl bg-red-950/40 p-4 text-sm text-red-100" role="alert" aria-labelledby="occasion-configuration-errors-title" data-testid="occasion-configuration-errors">
                    <h4 id="occasion-configuration-errors-title" class="flex items-center gap-2 font-bold"><AlertCircle class="h-4 w-4 shrink-0" />{{ t('Please correct the following') }}</h4>
                    <ul class="mt-2 list-disc space-y-1 pl-6"><li v-for="message in visibleErrors" :key="message">{{ serverMessage(message) }}</li></ul>
                </section>
            </section>
        </template>

        <section v-else class="rounded-2xl border border-dashed border-gold/40 bg-gold/5 p-6 text-center text-sm leading-6 text-charcoal/60">{{ t('Choose a gift bundle above to reveal its locked gifts, optional extras, and the separate surprise tier selection.') }}</section>
    </div>
</template>

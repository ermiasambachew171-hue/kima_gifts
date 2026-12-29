import { computed, reactive, watch } from 'vue';
import type { CartConfig, CartItem, Currency, Product, SurprisePackage } from '@/Types';
import { cartSubtotal, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { allOccasionCollections, allPackages, allProducts, artistServiceOffer, artistServiceSelection, artists, canonicalCatalogProduct, canonicalProduct, pageProps } from '@/Lib/data';
import { normalizeOptionSelection, normalizePresetOptions } from '@/Lib/options';
import { tierRequiresArtist } from '@/Lib/selection';
import { previewMode } from '@/Lib/environment';

const STORAGE_KEY = 'kima-cart-v1';
export const CHECKOUT_DRAFT_KEY = 'kima-checkout-draft-v1';
export const CHECKOUT_STEP_KEY = 'kima-checkout-step-v1';
const CURRENCY_KEY = 'kima-currency';
export const SURPRISE_CONFIG_STORAGE_KEY = 'kima-surprise-config-v1';

interface ShopState {
    items: CartItem[];
    currency: Currency;
    cartOpen: boolean;
    searchOpen: boolean;
    menuOpen: boolean;
    config: CartConfig;
    mutationError: string | null;
}

function readStorage<T>(key: string, fallback: T): T {
    try {
        const stored = localStorage.getItem(key);
        return stored ? JSON.parse(stored) as T : fallback;
    } catch {
        return fallback;
    }
}

function emptySurpriseConfig(): CartConfig {
    return { checkoutMode: null, packageSlug: null, servicePackageSlug: null, occasionSlug: null, artistId: null, artistServiceId: null, artistService: null, deliveryDate: null };
}

function validStoredDate(value: unknown): value is string {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const date = new Date(`${value}T00:00:00Z`);
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

function readSurpriseConfig(): CartConfig {
    const fallback = emptySurpriseConfig();
    const value = readStorage<unknown>(SURPRISE_CONFIG_STORAGE_KEY, null);
    if (!value || typeof value !== 'object' || Array.isArray(value)) return fallback;
    const stored = value as Partial<CartConfig>;
    if (validStoredDate(stored.deliveryDate)) fallback.deliveryDate = stored.deliveryDate;

    const validId = (id: unknown): id is number => typeof id === 'number' && Number.isInteger(id) && id > 0;
    const validText = (text: unknown): text is string => typeof text === 'string' && text.length > 0 && text.length <= 190;
    // Incomplete and legacy package/tier/gift-only selections are not restored.
    if (stored.checkoutMode !== 'occasion_bundle'
        || !validText(stored.packageSlug) || !validText(stored.servicePackageSlug) || !validText(stored.occasionSlug)) return fallback;

    return {
        checkoutMode: 'occasion_bundle',
        packageSlug: stored.packageSlug,
        servicePackageSlug: stored.servicePackageSlug,
        occasionSlug: stored.occasionSlug,
        artistId: validId(stored.artistId) ? stored.artistId : null,
        artistServiceId: validId(stored.artistServiceId) ? stored.artistServiceId : null,
        artistService: typeof stored.artistService === 'string' && stored.artistService.length <= 190 ? stored.artistService : null,
        deliveryDate: fallback.deliveryDate,
    };
}

function storedItems(): CartItem[] {
    const value = readStorage<unknown>(STORAGE_KEY, []);
    if (!Array.isArray(value)) return [];
    return value.flatMap((raw): CartItem[] => {
        if (!raw || typeof raw !== 'object') return [];
        const item = raw as Partial<CartItem>;
        if (!item.product || typeof item.product !== 'object' || !Number.isInteger(item.product.id)
            || typeof item.key !== 'string' || !Number.isInteger(item.quantity) || Number(item.quantity) < 1) return [];
        if (!item.product || typeof item.product !== 'object') return [];
        const product = canonicalCatalogProduct(item.product as Product);
        // Missing catalog records and incomplete/invalid option maps are not
        // resurrected from storage. Quick-add and restored lines follow the
        // same required-option rule as the server.
        if (!product) return [];
        const selectedOptions = normalizeOptionSelection(product, item.selectedOptions ?? {}, 'reject');
        if (!selectedOptions) return [];
        return [{
            key: item.key,
            product,
            quantity: Math.min(50, Number(item.quantity)),
            selectedOptions,
        }];
    });
}

function optionKey(options: Record<string, number>): string {
    return Object.keys(options).sort((a, b) => Number(a) - Number(b)).map((id) => `${id}-${options[id]}`).join(':');
}

const state = reactive<ShopState>({
    items: [],
    currency: 'ETB',
    cartOpen: false,
    searchOpen: false,
    menuOpen: false,
    config: emptySurpriseConfig(),
    mutationError: null,
});

let initialized = false;
let currencyRequest = 0;

export function useShop() {
    function selectedBundle(): SurprisePackage | undefined {
        return allPackages().find((item) => item.slug === state.config.packageSlug && item.type === 'gift_bundle');
    }
    function selectedTier(): SurprisePackage | undefined {
        return allPackages().find((item) => item.slug === state.config.servicePackageSlug && item.type === 'service_tier');
    }
    function selectedOccasion() {
        return allOccasionCollections().find((item) => item.slug === state.config.occasionSlug);
    }

    function syncPackageItems(selected: SurprisePackage | null, catalog: Product[]): boolean {
        if (!selected || selected.type !== 'gift_bundle') return false;
        const entries = selected.includedItems ?? [];
        const includedIds = new Set(entries.map((entry) => entry.productId));
        if (!entries.length
            || new Set(entries.map((entry) => entry.id)).size !== entries.length
            || includedIds.size !== entries.length) return false;

        // Build the complete replacement off to the side. A missing product,
        // duplicate preset, invalid quantity, or invalid preset option leaves
        // the existing bag untouched instead of producing a partial selection.
        const lockedLines: CartItem[] = [];
        for (const entry of entries) {
            const product = catalog.find((item) => item.id === entry.productId);
            if (!product || !Number.isSafeInteger(entry.id) || entry.id <= 0
                || !Number.isInteger(entry.quantity) || entry.quantity < 1 || entry.quantity > 50) return false;
            const canonical = canonicalProduct(product);
            const options = normalizePresetOptions(canonical, entry);
            if (!options) return false;
            lockedLines.push({
                key: `package-${entry.id}:${canonical.id}:${optionKey(options)}`,
                product: canonical,
                quantity: entry.quantity,
                selectedOptions: options,
                packageItemId: entry.id,
                packageSlug: selected.slug,
                locked: true,
            });
        }
        const retainedItems = state.items.filter((item) => !item.packageSlug && !includedIds.has(item.product.id));
        state.items = [...retainedItems, ...lockedLines];
        return true;
    }

    function restoreOccasionSelection(): void {
        state.items = state.items.filter((item) => !item.packageSlug);
        if (state.config.checkoutMode !== 'occasion_bundle') return;
        const bundle = selectedBundle();
        const tier = selectedTier();
        const occasion = selectedOccasion();
        const valid = !!bundle && !!tier && !!occasion
            && ['standard', 'vip', 'vvip'].includes(tier.tier ?? '')
            && !!occasion.packageIds?.includes(bundle.id)
            && Array.isArray(occasion.productIds)
            && !!bundle.includedItems?.length;
        if (!valid) {
            const deliveryDate = state.config.deliveryDate;
            state.config = { ...emptySurpriseConfig(), deliveryDate };
            return;
        }

        const included = new Set((bundle.includedItems ?? []).map((item) => item.productId));
        const eligible = new Set(occasion.productIds);
        state.items = state.items.filter((item) => !included.has(item.product.id) && eligible.has(item.product.id));
        if (!syncPackageItems(bundle, allProducts())) {
            const deliveryDate = state.config.deliveryDate;
            state.config = { ...emptySurpriseConfig(), deliveryDate };
            return;
        }

        const artist = artists().find((item) => item.id === state.config.artistId);
        if (!tierRequiresArtist(tier) || !artist || !artist.available
            || !occasion.artistIds?.includes(artist.id)) {
            state.config.artistId = null;
            state.config.artistServiceId = null;
            state.config.artistService = null;
        } else {
            const hasSavedService = state.config.artistServiceId !== null || !!state.config.artistService;
            const savedOffer = artistServiceSelection(artist, state.config.artistServiceId, state.config.artistService);
            const defaultOffer = artistServiceOffer(artist,
                tier.defaultArtistService?.id ?? tier.defaultArtistService?.name ?? null);
            if (savedOffer) {
                // Canonicalize valid legacy name/slug-only carts to the stable ID.
                state.config.artistServiceId = savedOffer.serviceId;
                state.config.artistService = savedOffer.name;
            } else if (!hasSavedService) {
                state.config.artistServiceId = defaultOffer?.serviceId ?? null;
                state.config.artistService = defaultOffer?.name ?? null;
            }
            // Keep an invalid saved ID/name pair intact for explicit review.
            // Neither restoration nor mounting may silently substitute a
            // different priced service and change the customer's total.
        }
    }

    if (!initialized && typeof window !== 'undefined') {
        initialized = true;
        state.items = storedItems();
        state.currency = readStorage<Currency>(CURRENCY_KEY, pageProps().currency === 'USD' ? 'USD' : 'ETB');
        state.config = readSurpriseConfig();
        restoreOccasionSelection();
    }

    watch(() => state.items, (items) => localStorage.setItem(STORAGE_KEY, JSON.stringify(items)), { deep: true });
    watch(() => state.currency, (currency) => localStorage.setItem(CURRENCY_KEY, JSON.stringify(currency)));
    watch(() => state.config, (config) => localStorage.setItem(SURPRISE_CONFIG_STORAGE_KEY, JSON.stringify(config)), { deep: true });

    const itemCount = computed(() => state.items.reduce((sum, item) => sum + item.quantity, 0));
    const selectionCount = computed(() => itemCount.value
        + (state.config.packageSlug ? 1 : 0)
        + (state.config.servicePackageSlug ? 1 : 0)
        + (state.config.artistId ? 1 : 0));
    const subtotal = computed(() => cartSubtotal(state.items, state.currency));
    const packageFee = computed(() => {
        const selected = selectedBundle();
        return selected ? state.currency === 'USD' ? selected.priceUsd : selected.priceEtb : 0;
    });
    const serviceFee = computed(() => {
        const selected = selectedTier();
        return selected ? state.currency === 'USD' ? selected.priceUsd : selected.priceEtb : 0;
    });
    const artistFee = computed(() => {
        const tier = selectedTier();
        const occasion = selectedOccasion();
        const selected = artists().find((item) => item.id === state.config.artistId);
        if (!tierRequiresArtist(tier) || !selected || !selected.available
            || !occasion?.artistIds?.includes(selected.id)) return 0;
        const offer = artistServiceSelection(selected, state.config.artistServiceId, state.config.artistService);
        return offer ? state.currency === 'USD' ? offer.priceUsd : offer.priceEtb : 0;
    });
    const validDeliverySelection = computed(() => {
        const bundle = selectedBundle();
        const tier = selectedTier();
        const occasion = selectedOccasion();
        return state.config.checkoutMode === 'occasion_bundle' && !!bundle && !!tier && !!occasion
            && !!occasion.packageIds?.includes(bundle.id);
    });
    const bundleDeliveryFee = computed(() => {
        const bundle = selectedBundle();
        if (!validDeliverySelection.value || !bundle) return 0;
        return state.currency === 'USD' ? bundle.deliveryFeeUsd : bundle.deliveryFeeEtb;
    });
    const serviceDeliveryFee = computed(() => {
        const tier = selectedTier();
        if (!validDeliverySelection.value || !tier) return 0;
        return state.currency === 'USD' ? tier.deliveryFeeUsd : tier.deliveryFeeEtb;
    });
    const deliveryFee = computed(() => bundleDeliveryFee.value + serviceDeliveryFee.value);
    const total = computed(() => subtotal.value + packageFee.value + serviceFee.value + artistFee.value + deliveryFee.value);

    function bagQuantity(productId: number, exceptKey?: string): number {
        return state.items
            .filter((item) => item.product.id === productId && item.key !== exceptKey)
            .reduce((total, item) => total + item.quantity, 0);
    }

    function extraMutationError(product: Product): string | null {
        if (state.config.checkoutMode !== 'occasion_bundle') return null;
        const bundle = selectedBundle();
        if (!bundle) return 'Choose a gift bundle before adding extras.';
        if ((bundle.includedItems ?? []).some((item) => item.productId === product.id)) return `${product.name} is locked in this bundle and cannot be added as an extra.`;
        const occasion = selectedOccasion();
        if (!occasion?.productIds?.includes(product.id)) return `${product.name} is not eligible as an extra for this occasion.`;
        return null;
    }

    function normalizedExtraOptions(product: Product, selectedOptions: Record<string, number>): Record<string, number> | null {
        return normalizeOptionSelection(product, selectedOptions, 'reject');
    }

    function addItem(product: Product, quantity = 1, selectedOptions: Record<string, number> = {}, metadata: { openCart?: boolean } = {}): number {
        if (!canonicalCatalogProduct(product)) {
            state.mutationError = 'This gift is no longer available in the current catalog.';
            return 0;
        }
        product = canonicalProduct(product);
        state.mutationError = extraMutationError(product);
        if (state.mutationError) {
            if (metadata.openCart ?? true) state.cartOpen = true;
            return 0;
        }
        const options = normalizedExtraOptions(product, selectedOptions);
        if (!options) {
            state.mutationError = `Choose valid options for ${product.name}.`;
            return 0;
        }
        const requested = Math.floor(quantity);
        const available = Math.max(0, Math.floor(product.stock));
        const remaining = Math.max(0, available - bagQuantity(product.id));
        if (!Number.isFinite(requested) || requested < 1 || !remaining) {
            state.mutationError = `No additional stock is available for ${product.name}.`;
            return 0;
        }

        const key = `${product.id}:${optionKey(options)}`;
        const existing = state.items.find((item) => item.key === key && !item.packageSlug);
        const lineRemaining = Math.max(0, 50 - (existing?.quantity ?? 0));
        if (!lineRemaining) {
            state.mutationError = `Each gift configuration is limited to 50 units of ${product.name}.`;
            return 0;
        }
        const added = Math.min(requested, remaining, lineRemaining);
        if (existing) existing.quantity += added;
        else state.items.push({ key, product, quantity: added, selectedOptions: options });
        if (metadata.openCart ?? true) state.cartOpen = true;
        state.mutationError = null;
        return added;
    }

    function updateQuantity(key: string, quantity: number): void {
        const item = state.items.find((entry) => entry.key === key);
        if (!item || item.locked || item.packageSlug) return;
        state.mutationError = extraMutationError(item.product);
        if (state.mutationError) return;
        const requested = Math.floor(quantity);
        const available = Math.max(0, Math.floor(item.product.stock));
        const maximum = Math.min(50, Math.max(0, available - bagQuantity(item.product.id, key)));
        if (!Number.isFinite(requested)) return;
        if (requested < 1 || maximum < 1) state.items = state.items.filter((entry) => entry.key !== key);
        else item.quantity = Math.min(requested, maximum);
        state.mutationError = null;
    }

    function updateItemOptions(key: string, selectedOptions: Record<string, number>): boolean {
        const itemIndex = state.items.findIndex((entry) => entry.key === key);
        if (itemIndex < 0) return false;
        const item = state.items[itemIndex]!;
        if (item.locked || item.packageSlug) return false;
        if (!canonicalCatalogProduct(item.product)) {
            state.mutationError = 'This gift is no longer available in the current catalog.';
            return false;
        }
        const product = canonicalProduct(item.product);
        state.mutationError = extraMutationError(product);
        if (state.mutationError) return false;
        const options = normalizedExtraOptions(product, selectedOptions);
        if (!options) {
            state.mutationError = `Choose valid options for ${product.name}.`;
            return false;
        }

        // Option changes retain the aggregate quantity. Recheck it against the
        // runtime catalog so a stale saved bag cannot bypass stock limits.
        const available = Math.max(0, Math.floor(product.stock));
        if (bagQuantity(product.id) > available) {
            state.mutationError = `Only ${available} units are available across the bundle and all extra configurations of ${product.name}.`;
            return false;
        }
        const nextOptionKey = optionKey(options);
        const nextKey = `${product.id}:${nextOptionKey}`;
        const existingIndex = state.items.findIndex((entry, index) => {
            if (index === itemIndex || entry.locked || entry.packageSlug || entry.product.id !== product.id) return false;
            const existingOptions = normalizeOptionSelection(product, entry.selectedOptions, 'reject');
            return !!existingOptions && optionKey(existingOptions) === nextOptionKey;
        });
        // A legacy/forged key must never cause two different configurations to
        // share a Vue key or cause the wrong line to be removed.
        if (state.items.some((entry, index) => index !== itemIndex && index !== existingIndex && entry.key === nextKey)) {
            state.mutationError = `The selected configuration for ${product.name} conflicts with another bag line. Review your bag.`;
            return false;
        }

        if (existingIndex >= 0) {
            const existing = state.items[existingIndex]!;
            const combined = existing.quantity + item.quantity;
            if (combined > 50) {
                state.mutationError = `Each gift configuration is limited to 50 units of ${product.name}.`;
                return false;
            }
            // All checks are complete before either line is changed.
            existing.key = nextKey;
            existing.product = product;
            existing.selectedOptions = options;
            existing.quantity = combined;
            state.items = state.items.filter((_, index) => index !== itemIndex);
        } else {
            item.key = nextKey;
            item.product = product;
            item.selectedOptions = options;
        }
        state.mutationError = null;
        return true;
    }

    function removeItem(key: string): void {
        const item = state.items.find((entry) => entry.key === key);
        if (item?.packageSlug || item?.locked) return;
        state.items = state.items.filter((entry) => entry.key !== key);
        state.mutationError = null;
    }

    function removePackage(): void {
        const slug = state.config.packageSlug;
        if (slug) state.items = state.items.filter((item) => item.packageSlug !== slug);
        const deliveryDate = state.config.deliveryDate;
        state.config = { ...emptySurpriseConfig(), deliveryDate };
        state.mutationError = null;
    }

    function removeArtist(): void {
        state.config.artistId = null;
        state.config.artistServiceId = null;
        state.config.artistService = null;
    }

    function clearSelection(): void {
        state.items = [];
        removePackage();
    }

    function clearCart(): void {
        clearSelection();
        state.config.deliveryDate = null;
        state.mutationError = null;
        try {
            sessionStorage.removeItem(CHECKOUT_DRAFT_KEY);
            sessionStorage.removeItem(CHECKOUT_STEP_KEY);
        } catch {
            // Storage can be unavailable in hardened browser contexts.
        }
    }

    function setCurrency(next: Currency): void {
        const previous = state.currency;
        if (previous === next) return;
        const request = ++currencyRequest;
        state.currency = next;
        if (previewMode) return;

        const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
        const token = cookie ? decodeURIComponent(cookie.slice(cookie.indexOf('=') + 1)) : '';
        void fetch('/api/v1/currency', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
            body: JSON.stringify({ currency: next }),
        }).then((response) => {
            if (!response.ok) throw new Error('Currency could not be saved.');
        }).catch(() => {
            if (request === currencyRequest) state.currency = previous;
        });
    }

    function toggleCurrency(): void {
        setCurrency(state.currency === 'ETB' ? 'USD' : 'ETB');
    }

    return {
        state,
        itemCount,
        selectionCount,
        subtotal,
        packageFee,
        serviceFee,
        artistFee,
        deliveryFee,
        bundleDeliveryFee,
        serviceDeliveryFee,
        total,
        addItem,
        updateQuantity,
        updateItemOptions,
        removeItem,
        syncPackageItems,
        removePackage,
        removeArtist,
        clearSelection,
        clearCart,
        setCurrency,
        toggleCurrency,
        unitPrice: (item: CartItem) => productPrice(item.product, state.currency) + selectedOptionsPrice(item.product, item.selectedOptions, state.currency),
    };
}

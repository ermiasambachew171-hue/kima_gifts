import { computed, reactive, watch } from 'vue';
import type { CartConfig, CartItem, Currency, Product } from '@/Types';
import { cartSubtotal, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { addons, artists, canonicalProduct, packages, pageProps } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';

const STORAGE_KEY = 'kima-cart-v1';
export const CHECKOUT_DRAFT_KEY = 'kima-checkout-draft-v1';
const CURRENCY_KEY = 'kima-currency';
export const SURPRISE_CONFIG_STORAGE_KEY = 'kima-surprise-config-v1';

interface ShopState {
    items: CartItem[];
    currency: Currency;
    cartOpen: boolean;
    searchOpen: boolean;
    menuOpen: boolean;
    config: CartConfig;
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
    return { packageSlug: null, occasionSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate: null };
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
    const validId = (id: unknown): id is number => typeof id === 'number' && Number.isInteger(id) && id > 0;
    const validText = (text: unknown): text is string => typeof text === 'string' && text.length > 0 && text.length <= 190;

    return {
        packageSlug: validText(stored.packageSlug) ? stored.packageSlug : null,
        occasionSlug: validText(stored.occasionSlug) ? stored.occasionSlug : null,
        addonIds: Array.isArray(stored.addonIds) ? [...new Set(stored.addonIds.filter(validId))].slice(0, 20) : [],
        artistId: validId(stored.artistId) ? stored.artistId : null,
        artistService: validText(stored.artistService) ? stored.artistService : null,
        deliveryDate: validStoredDate(stored.deliveryDate) ? stored.deliveryDate : null,
    };
}

const state = reactive<ShopState>({
    items: [],
    currency: 'ETB',
    cartOpen: false,
    searchOpen: false,
    menuOpen: false,
    config: emptySurpriseConfig(),
});

let initialized = false;
let currencyRequest = 0;

export function useShop() {
    if (!initialized && typeof window !== 'undefined') {
        initialized = true;
        state.items = readStorage<CartItem[]>(STORAGE_KEY, []).map((item) => ({
            ...item,
            product: canonicalProduct(item.product),
        }));
        state.currency = readStorage<Currency>(CURRENCY_KEY, pageProps().currency === 'USD' ? 'USD' : 'ETB');
        state.config = readSurpriseConfig();
    }

    watch(() => state.items, (items) => localStorage.setItem(STORAGE_KEY, JSON.stringify(items)), { deep: true });
    watch(() => state.currency, (currency) => localStorage.setItem(CURRENCY_KEY, JSON.stringify(currency)));
    watch(() => state.config, (config) => localStorage.setItem(SURPRISE_CONFIG_STORAGE_KEY, JSON.stringify(config)), { deep: true });

    const itemCount = computed(() => state.items.reduce((sum, item) => sum + item.quantity, 0));
    const selectionCount = computed(() => itemCount.value
        + (state.config.packageSlug ? 1 : 0)
        + (state.config.artistId ? 1 : 0)
        + state.config.addonIds.length);
    const subtotal = computed(() => cartSubtotal(state.items, state.currency));
    const packageFee = computed(() => {
        const selected = packages().find((item) => item.slug === state.config.packageSlug);
        if (!selected) return 0;
        return state.currency === 'USD' ? selected.priceUsd : selected.priceEtb;
    });
    const artistFee = computed(() => {
        const selected = artists().find((item) => item.id === state.config.artistId);
        if (!selected) return 0;
        return state.currency === 'USD' ? selected.feeUsd : selected.feeEtb;
    });
    const addonsFee = computed(() => addons().filter((item) => state.config.addonIds.includes(item.id)).reduce((sum, item) => sum + (state.currency === 'USD' ? item.priceUsd : item.priceEtb), 0));
    const deliveryFee = computed(() => state.items.length || state.config.packageSlug
        ? state.currency === 'USD' ? 2 : 100
        : 0);
    const total = computed(() => subtotal.value + packageFee.value + artistFee.value + addonsFee.value + deliveryFee.value);

    function bagQuantity(productId: number, exceptKey?: string): number {
        return state.items
            .filter((item) => item.product.id === productId && item.key !== exceptKey)
            .reduce((total, item) => total + item.quantity, 0);
    }

    function addItem(product: Product, quantity = 1, selectedOptions: Record<string, number> = {}): number {
        // Catalog records may be localized for display. Persist only the
        // canonical server/demo record so either language can be restored.
        product = canonicalProduct(product);
        const requested = Math.max(0, Math.floor(quantity));
        const available = Math.max(0, Math.floor(product.stock));
        const remaining = Math.max(0, available - bagQuantity(product.id));
        if (!Number.isFinite(requested) || !requested || !remaining) return 0;

        const key = `${product.id}:${Object.keys(selectedOptions).sort().map((id) => `${id}-${selectedOptions[id]}`).join(':')}`;
        const existing = state.items.find((item) => item.key === key);
        const added = Math.min(requested, remaining);
        if (!added) return 0;

        if (existing) existing.quantity += added;
        else state.items.push({ key, product, quantity: added, selectedOptions });
        state.cartOpen = true;

        return added;
    }

    function updateQuantity(key: string, quantity: number) {
        const item = state.items.find((entry) => entry.key === key);
        if (!item) return;
        const requested = Math.floor(quantity);
        const available = Math.max(0, Math.floor(item.product.stock));
        const maximum = Math.max(0, available - bagQuantity(item.product.id, key));
        if (!Number.isFinite(requested) || requested < 1 || maximum < 1) state.items = state.items.filter((entry) => entry.key !== key);
        else item.quantity = Math.min(requested, maximum);
    }

    function removeItem(key: string) {
        state.items = state.items.filter((item) => item.key !== key);
    }

    function removePackage() {
        state.config.packageSlug = null;
        state.config.occasionSlug = null;
        state.config.addonIds = [];
        state.config.artistId = null;
        state.config.artistService = null;
    }

    function removeArtist() {
        state.config.artistId = null;
        state.config.artistService = null;
    }

    function removeAddon(id: number) {
        state.config.addonIds = state.config.addonIds.filter((addonId) => addonId !== id);
    }

    function clearSelection() {
        state.items = [];
        removePackage();
        // Clearing the bag must not erase a customer's delivery-date draft.
    }

    function clearCart() {
        clearSelection();
        state.config.deliveryDate = null;
        try {
            sessionStorage.removeItem(CHECKOUT_DRAFT_KEY);
        } catch {
            // Storage can be unavailable in hardened browser contexts.
        }
    }

    function setCurrency(next: Currency) {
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

    function toggleCurrency() {
        setCurrency(state.currency === 'ETB' ? 'USD' : 'ETB');
    }

    return {
        state,
        itemCount,
        selectionCount,
        subtotal,
        packageFee,
        artistFee,
        addonsFee,
        deliveryFee,
        total,
        addItem,
        updateQuantity,
        removeItem,
        removePackage,
        removeArtist,
        removeAddon,
        clearSelection,
        clearCart,
        setCurrency,
        toggleCurrency,
        unitPrice: (item: CartItem) => productPrice(item.product, state.currency) + selectedOptionsPrice(item.product, item.selectedOptions, state.currency),
    };
}

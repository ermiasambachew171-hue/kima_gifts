import { computed, reactive, watch } from 'vue';
import type { CartConfig, CartItem, Currency, Product } from '@/Types';
import { cartSubtotal, productPrice, selectedOptionsPrice } from '@/Lib/pricing';
import { addons, artists, packages, pageProps } from '@/Lib/data';
import { previewMode } from '@/Lib/environment';

const STORAGE_KEY = 'kima-cart-v1';
const CURRENCY_KEY = 'kima-currency';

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

const state = reactive<ShopState>({
    items: [],
    currency: 'ETB',
    cartOpen: false,
    searchOpen: false,
    menuOpen: false,
    config: { packageSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate: null },
});

let initialized = false;
let currencyRequest = 0;

export function useShop() {
    if (!initialized && typeof window !== 'undefined') {
        initialized = true;
        state.items = readStorage<CartItem[]>(STORAGE_KEY, []);
        state.currency = readStorage<Currency>(CURRENCY_KEY, pageProps().currency === 'USD' ? 'USD' : 'ETB');
    }

    watch(() => state.items, (items) => localStorage.setItem(STORAGE_KEY, JSON.stringify(items)), { deep: true });
    watch(() => state.currency, (currency) => localStorage.setItem(CURRENCY_KEY, JSON.stringify(currency)));

    const itemCount = computed(() => state.items.reduce((sum, item) => sum + item.quantity, 0));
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

    function clearCart() {
        state.items = [];
        state.config = { packageSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate: null };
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
        subtotal,
        packageFee,
        artistFee,
        addonsFee,
        deliveryFee,
        total,
        addItem,
        updateQuantity,
        removeItem,
        clearCart,
        setCurrency,
        toggleCurrency,
        unitPrice: (item: CartItem) => productPrice(item.product, state.currency) + selectedOptionsPrice(item.product, item.selectedOptions, state.currency),
    };
}

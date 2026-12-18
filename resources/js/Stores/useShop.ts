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
    const deliveryFee = computed(() => state.currency === 'USD' ? 2 : 100);
    const total = computed(() => subtotal.value + packageFee.value + artistFee.value + addonsFee.value + deliveryFee.value);

    function addItem(product: Product, quantity = 1, selectedOptions: Record<string, number> = {}) {
        const key = `${product.id}:${Object.keys(selectedOptions).sort().map((id) => `${id}-${selectedOptions[id]}`).join(':')}`;
        const existing = state.items.find((item) => item.key === key);
        if (existing) existing.quantity += quantity;
        else state.items.push({ key, product, quantity, selectedOptions });
        state.cartOpen = true;
    }

    function updateQuantity(key: string, quantity: number) {
        const item = state.items.find((entry) => entry.key === key);
        if (!item) return;
        if (quantity < 1) state.items = state.items.filter((entry) => entry.key !== key);
        else item.quantity = Math.min(quantity, item.product.stock);
    }

    function removeItem(key: string) {
        state.items = state.items.filter((item) => item.key !== key);
    }

    function clearCart() {
        state.items = [];
        state.config = { packageSlug: null, addonIds: [], artistId: null, artistService: null, deliveryDate: null };
    }

    function toggleCurrency() {
        const previous = state.currency;
        const next = previous === 'ETB' ? 'USD' : 'ETB';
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
            state.currency = previous;
        });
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
        toggleCurrency,
        unitPrice: (item: CartItem) => productPrice(item.product, state.currency) + selectedOptionsPrice(item.product, item.selectedOptions, state.currency),
    };
}

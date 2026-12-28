// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Lib/environment', () => ({
    previewMode: false,
    navigate: vi.fn(),
    currentPath: () => window.location.pathname,
    queryParams: () => new URLSearchParams(window.location.search),
}));

import { demoProducts } from '../../resources/js/Data/demo';
import { cartSubtotal, formatMoney, selectedOptionsPrice } from '../../resources/js/Lib/pricing';
import { setPageProps } from '../../resources/js/Lib/page';
import { useShop } from '../../resources/js/Stores/useShop';

const rose = demoProducts.find((product) => product.slug === 'red-rose-gift-box')!;
const flowerOption = (product: typeof rose, index: number) => Object.fromEntries(
    product.attributes.map((attribute, attributeIndex) => [
        attribute.id,
        attribute.options[attributeIndex === 0 ? index : 0]!.id,
    ]),
);

beforeEach(() => {
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve({ ok: true })));
    setPageProps({ storefrontCatalog: { products: demoProducts, packages: [], artists: [], occasions: [] } });
    localStorage.clear();
    sessionStorage.clear();
    const shop = useShop();
    shop.clearCart();
    shop.state.cartOpen = false;
    shop.state.currency = 'ETB';
});

afterEach(() => {
    vi.unstubAllGlobals();
    setPageProps({});
});

describe('storefront pricing', () => {
    it('adds only the selected option prices', () => {
        const flowerOption = rose.attributes[0]!.options[1]!;
        const packagingOption = rose.attributes[1]!.options[1]!;
        expect(selectedOptionsPrice(rose, { [rose.attributes[0]!.id]: flowerOption.id }, 'ETB')).toBe(500);
        expect(selectedOptionsPrice(rose, {
            [rose.attributes[0]!.id]: flowerOption.id,
            [rose.attributes[1]!.id]: packagingOption.id,
        }, 'USD')).toBe(15);
    });

    it('multiplies configured unit prices by quantity', () => {
        const option = rose.attributes[0]!.options[1]!;
        expect(cartSubtotal([{ key: 'rose', product: rose, quantity: 2, selectedOptions: { [rose.attributes[0]!.id]: option.id } }], 'ETB')).toBe(4300);
        expect(formatMoney(1650, 'ETB')).toBe('ETB 1,650');
        expect(formatMoney(29.99, 'USD')).toBe('USD 29.99');
    });
});

describe('persistent gift bag', () => {
    it('adds, updates, and removes configured items', () => {
        const shop = useShop();
        shop.addItem(rose, 1, flowerOption(rose, 0));
        expect(shop.itemCount.value).toBe(1);
        expect(shop.state.cartOpen).toBe(true);
        const key = shop.state.items[0]!.key;
        shop.updateQuantity(key, 3);
        expect(shop.itemCount.value).toBe(3);
        shop.updateQuantity(key, 0);
        expect(shop.state.items).toHaveLength(0);
    });

    it('never adds or increments beyond current stock', () => {
        const shop = useShop();
        const limited = { ...rose, stock: 2 };
        expect(shop.addItem(limited, 3, flowerOption(rose, 0))).toBe(2);
        expect(shop.addItem(limited, 1, flowerOption(rose, 0))).toBe(0);
        expect(shop.state.items[0]!.quantity).toBe(2);
        shop.updateQuantity(shop.state.items[0]!.key, 10);
        expect(shop.state.items[0]!.quantity).toBe(2);
        expect(shop.addItem({ ...rose, stock: 0 }, 1, flowerOption(rose, 0))).toBe(0);
    });

    it('shares the stock limit across different option configurations', () => {
        const shop = useShop();
        const limited = { ...rose, stock: 3 };
        const first = flowerOption(rose, 0);
        const second = flowerOption(rose, 1);

        expect(shop.addItem(limited, 2, first)).toBe(2);
        expect(shop.addItem(limited, 2, second)).toBe(1);
        expect(shop.state.items).toHaveLength(2);
        expect(shop.itemCount.value).toBe(3);
        expect(shop.addItem(limited, 1, first)).toBe(0);

        shop.updateQuantity(shop.state.items[1]!.key, 3);
        expect(shop.state.items[1]!.quantity).toBe(1);
        shop.updateQuantity(shop.state.items[0]!.key, 3);
        expect(shop.state.items[0]!.quantity).toBe(2);
    });

    it('switches currency without converting client-side prices', () => {
        const shop = useShop();
        shop.toggleCurrency();
        expect(shop.state.currency).toBe('USD');
        shop.addItem(rose, 1, flowerOption(rose, 0));
        expect(shop.subtotal.value).toBe(rose.priceUsd + rose.attributes[0]!.options[0]!.extraPriceUsd + rose.attributes[1]!.options[0]!.extraPriceUsd);
    });
});

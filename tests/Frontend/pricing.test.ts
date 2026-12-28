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

    it('recalculates a configured line and the bag totals when its options change', () => {
        const shop = useShop();
        const initial = flowerOption(rose, 0);
        const updated = flowerOption(rose, 1);
        shop.addItem(rose, 2, initial);
        const key = shop.state.items[0]!.key;
        const initialSubtotal = shop.subtotal.value;

        expect(shop.updateItemOptions(key, updated)).toBe(true);
        const line = shop.state.items[0]!;
        expect(line.selectedOptions).toEqual(updated);
        expect(line.key).not.toBe(key);
        expect(shop.unitPrice(line)).toBe(shop.unitPrice({ ...line, selectedOptions: initial }) + 500);
        expect(shop.subtotal.value).toBe(initialSubtotal + 1000);
        expect(shop.total.value).toBe(shop.subtotal.value);
    });

    it('keeps server-owned locked lines read-only during extra mutations', () => {
        const shop = useShop();
        shop.state.items.push({
            key: 'package-locked-rose', product: rose, quantity: 1, selectedOptions: flowerOption(rose, 0),
            packageItemId: 9001, packageSlug: 'administrator-bundle', locked: true,
        });
        const before = JSON.parse(JSON.stringify(shop.state.items));

        expect(shop.updateItemOptions('package-locked-rose', flowerOption(rose, 1))).toBe(false);
        shop.removeItem('package-locked-rose');
        expect(shop.state.items).toEqual(before);
    });

    it('rejects missing, unknown, and over-stock option updates without changing the line', () => {
        const shop = useShop();
        const initial = flowerOption(rose, 0);
        shop.addItem(rose, 2, initial);
        const line = shop.state.items[0]!;
        const before = JSON.parse(JSON.stringify(shop.state.items));

        expect(shop.updateItemOptions(line.key, {})).toBe(false);
        expect(shop.state.items).toEqual(before);
        expect(shop.state.mutationError).toContain('Choose valid options');
        expect(shop.updateItemOptions(line.key, { ...initial, [rose.attributes[0]!.id]: 999999 })).toBe(false);
        expect(shop.state.items).toEqual(before);

        line.product = { ...line.product, stock: 1 };
        const overStockBefore = JSON.parse(JSON.stringify(shop.state.items));
        expect(shop.updateItemOptions(line.key, flowerOption(rose, 1))).toBe(false);
        expect(shop.state.items).toEqual(overStockBefore);
        expect(shop.state.mutationError).toContain('Only 1 units are available');
    });

    it('merges matching configurations only after checking their combined line limit', () => {
        const shop = useShop();
        const first = flowerOption(rose, 0);
        const second = flowerOption(rose, 1);
        const ampleStock = { ...rose, stock: 100 };
        shop.addItem(ampleStock, 2, first);
        shop.addItem(ampleStock, 3, second);
        const firstKey = shop.state.items[0]!.key;

        expect(shop.updateItemOptions(firstKey, second)).toBe(true);
        expect(shop.state.items).toHaveLength(1);
        expect(shop.state.items[0]).toMatchObject({ quantity: 5, selectedOptions: second });
        expect(shop.subtotal.value).toBe(5 * shop.unitPrice(shop.state.items[0]!));

        shop.clearCart();
        shop.addItem(ampleStock, 50, first);
        shop.addItem(ampleStock, 1, second);
        const before = JSON.parse(JSON.stringify(shop.state.items));
        expect(shop.updateItemOptions(shop.state.items[0]!.key, second)).toBe(false);
        expect(shop.state.items).toEqual(before);
        expect(shop.state.mutationError).toContain('limited to 50');
    });
});
